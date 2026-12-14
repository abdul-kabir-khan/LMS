import { randomBytes, randomUUID, createCipheriv, createDecipheriv, createHash } from 'node:crypto'
import { spawn } from 'node:child_process'
import { createReadStream, createWriteStream } from 'node:fs'
import { access, appendFile, mkdir, open, readFile, readdir, rename, writeFile } from 'node:fs/promises'
import { Readable, Writable } from 'node:stream'
import { pipeline } from 'node:stream/promises'
import { homedir } from 'node:os'
import { join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = fileURLToPath(new URL('../', import.meta.url))
const directory = process.env.LMS2_BACKUP_DIR || join(homedir(), 'LMS2 Backups')
const keyFile = process.env.LMS2_BACKUP_KEY_FILE || join(homedir(), '.lms2', 'recovery.key')
const compose = ['compose','-p','lms2','-f','docker-compose.yml','-f','docker-compose.windows.yml','exec','-T']

// A separate, randomly generated 96-bit nonce for each encrypted stream.
// Bind both the archive name and payload type to the authentication tag.
export async function encrypt(source, file, key, label) {
    const nonce = randomBytes(12)
    const cipher = createCipheriv('aes-256-gcm', key, nonce)
    cipher.setAAD(Buffer.from(label))
    await writeFile(file, nonce, {flag:'wx',mode:0o600})
    await pipeline(source, cipher, createWriteStream(file, {flags:'a'}))
    await appendFile(file, cipher.getAuthTag())
}

export async function decrypt(file, key, label, sink) {
    const fd = await open(file, 'r')
    try {
        const {size} = await fd.stat()
        if (size < 28) throw new Error('Incomplete backup')
        const nonce = Buffer.alloc(12), tag = Buffer.alloc(16)
        await fd.read(nonce,0,12,0)
        await fd.read(tag,0,16,size-16)
        const cipher = createDecipheriv('aes-256-gcm', key, nonce)
        cipher.setAAD(Buffer.from(label))
        cipher.setAuthTag(tag)
        const source = size === 28 ? Readable.from([]) : createReadStream(file,{fd:fd.fd,autoClose:false,start:12,end:size-17})
        await pipeline(source,cipher,sink)
    } finally {
        await fd.close()
    }
}

function docker(args, input = false) {
    const child = spawn('docker',args,{cwd:root,windowsHide:true,stdio:[input?'pipe':'ignore','pipe','inherit']})
    const done = new Promise((ok,fail)=>{
        child.once('error',fail)
        child.once('close',code=>code === 0 ? ok() : fail(new Error('Docker operation failed ('+code+')')))
    })
    return {child,done}
}

const media = String.raw`
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (App\Modules\Platform\Models\File::query()->lazyById() as $file) {
    $stream = Illuminate\Support\Facades\Storage::disk($file->disk)->readStream($file->key);
    if (!is_resource($stream)) {fwrite(STDERR,"Cannot read file ".$file->id);exit(1);}
    echo $file->id." ".$file->size."\n";
    if (fpassthru($stream) !== $file->size) {exit(1);}
    fclose($stream);
}
echo "END\n";
`

const restore = `
set -eu
dir=$(mktemp -d)
initdb -D "$dir" -A trust >/dev/null
pg_ctl -D "$dir" -l "$dir/log" -o "-k /tmp -c listen_addresses='' -c shared_buffers=16MB" -w start >/dev/null
export PGHOST=/tmp
pg_restore --exit-on-error --no-owner --no-privileges -d postgres
psql -X -At -v ON_ERROR_STOP=1 -d postgres -c "
  select json_build_object(
    'students',(select count(*) from students),
    'accounts',(select count(*) from users),
    'enrollments',(select count(*) from enrollments),
    'invoices',(select count(*) from invoices),
    'payments',(select count(*) from payments),
    'receipts',(select count(*) from receipts),
    'certificates',(select count(*) from certificates),
    'files',(select coalesce(json_agg(json_build_array(id,size,checksum) order by id),'[]'::json) from files)
  )"
pg_ctl -D "$dir" -w stop >/dev/null
`

export async function verifyFiles(stream, records, target = null) {
    let header='', current=null, index=0, ended=false
    for await (let chunk of stream) {
        while (chunk.length) {
            if (ended) throw new Error('Unexpected data after media archive')
            if (!current) {
                const pos = chunk.indexOf(10)
                if (pos < 0) {
                    header += chunk.toString()
                    if (header.length>100) throw new Error('Invalid media header')
                    break
                }
                header += chunk.subarray(0,pos).toString()
                chunk = chunk.subarray(pos+1)
                if (header==='END') { ended=true;continue }
                const [id,size,digest] = records[index++] || []
                if (header!==id+' '+size || !Number.isSafeInteger(size) || size<0) throw new Error('Files differ from the database snapshot')
                if (!Number.isSafeInteger(id) || id<1) throw new Error('Invalid file ID')
                current = {left:size,hash:createHash('sha256'),digest, path:target && join(target,String(id))}
                if (target) await writeFile(current.path,Buffer.alloc(0),{flag:'wx',mode:0o600})
                header=''
            }
            const length = Math.min(current.left,chunk.length)
            if (current.path) await appendFile(current.path,chunk.subarray(0,length))
            current.hash.update(chunk.subarray(0,length))
            current.left -= length
            chunk = chunk.subarray(length)
            if (!current.left) {
                if (current.hash.digest('hex')!==current.digest) throw new Error('Private file checksum mismatch')
                current=null
            }
        }
    }
    if (!ended || records.length!==index) throw new Error('Incomplete private file set')
}

async function verify(folder,key,id,target = null) {
    const db = join(folder,'database.enc')
    // Authenticate the complete dump before handing it to pg_restore.
    await decrypt(db,key,id+'/db',new Writable({write(chunk,encoding,done){done()}}))
    const {child,done} = docker(['run','--rm','--pull=never','--network=none','-i','--user=postgres',
        '--tmpfs','/tmp:rw,mode=1777','--entrypoint','sh','postgres:16-alpine','-ec',restore],true)
    let output=''
    child.stdout.setEncoding('utf8').on('data',chunk=>{output+=chunk})
    await Promise.all([done,decrypt(db,key,id+'/db',child.stdin)])
    const {files,...totals} = JSON.parse(output)
    await decrypt(join(folder,'media.enc'),key,id+'/media',async stream=>verifyFiles(stream,files))
    if (target) {
        await mkdir(target,{mode:0o700})
        const media = join(target,'files')
        await mkdir(media,{mode:0o700})
        await decrypt(db,key,id+'/db',createWriteStream(join(target,'database.dump'),{flags:'wx',mode:0o600}))
        await decrypt(join(folder,'media.enc'),key,id+'/media',async stream=>verifyFiles(stream,files,media))
        console.log('Recovered database dump and files by numeric ID to',target)
    }
    console.log('Restored into isolated PostgreSQL. Private file checksums verified.', {...totals,files:files.length})
}

async function main() {
    const action = process.argv[2] || 'create'
    if (!['create','verify','daily','recover'].includes(action)) throw new Error('Choose create, daily, verify or recover')
    await mkdir(directory,{recursive:true,mode:0o700})
    const existing = (await readdir(directory)).filter(name=>/^lms2-\d{4}-\d\d-\d\d-[a-f0-9-]{36}$/.test(name)).sort()
    const day = new Date().toISOString().slice(0,10)
    try { await access(keyFile) } catch {
        if (existing.length || ['verify','recover'].includes(action) || process.env.LMS2_BACKUP_KEY_FILE) throw new Error('Recovery key missing. Restore the original key.')
        await mkdir(join(homedir(),'.lms2'),{recursive:true,mode:0o700})
        await writeFile(keyFile,randomBytes(32),{flag:'wx',mode:0o600})
        console.log('Keep a separate secure copy of the recovery key at',keyFile)
    }
    const key = await readFile(keyFile)
    if (key.length!==32) throw new Error('Invalid recovery key')
    if (['verify','recover'].includes(action)) {
        const id = process.argv[3] || (await readFile(join(directory,'latest.txt'),'utf8')).trim()
        if (!existing.includes(id)) throw new Error('Backup not found')
        if (action==='recover' && !process.argv[4]) throw new Error('Supply a backup ID and a new recovery directory')
        return verify(join(directory,id),key,id,action==='recover' ? resolve(process.argv[4]) : null)
    }
    if (action==='daily' && existing.some(name=>name.startsWith('lms2-'+day+'-'))) return
    const id='lms2-'+day+'-'+randomUUID()
    const folder=join(directory,id+'.partial')
    await mkdir(folder,{mode:0o700})
    const backup = async (args,path,label) => {
        const {child,done} = docker([...compose,...args])
        await Promise.all([done,encrypt(child.stdout,join(folder,path),key,id+'/'+label)])
    }
    await backup(['postgres','sh','-ec','exec pg_dump -Fc --no-owner --no-privileges -U "$POSTGRES_USER" "$POSTGRES_DB"'],'database.enc','db')
    await backup(['app','php','-r',media],'media.enc','media')
    await verify(folder,key,id)
    await rename(folder,join(directory,id))
    await writeFile(join(directory,'latest.txt'),id)
    console.log('Verified backup saved in',join(directory,id))
}

if (resolve(process.argv[1])===fileURLToPath(import.meta.url)) {
    main().catch(error=>{ console.error('Backup failed.',error.message); process.exitCode=1 })
}
