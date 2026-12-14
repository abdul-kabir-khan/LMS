import { test } from 'node:test'
import assert from 'node:assert/strict'
import { randomBytes, createHash } from 'node:crypto'
import { mkdtemp, readFile, unlink, rmdir, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { Readable, Writable } from 'node:stream'
import { encrypt, decrypt, verifyFiles } from '../bin/backup.mjs'

test('backup authentication covers ciphertext, key and snapshot identity',async t=>{
    const dir = await mkdtemp(join(tmpdir(),'ims-backup-test-'))
    const file = join(dir,'test.enc')
    t.after(async()=>{await unlink(file);await rmdir(dir)})
    const key=randomBytes(32)
    const plaintext=Buffer.from('demo receipt and grade')
    await encrypt(Readable.from([plaintext]),file,key,'one/db')
    const bytes=await readFile(file)
    assert.equal(bytes.includes(plaintext),false)
    const read=async (k,label)=>{
        const parts=[]
        await decrypt(file,k,label,new Writable({write(chunk,encoding,next){parts.push(chunk);next()}}))
        return Buffer.concat(parts)
    }
    assert.deepEqual(await read(key,'one/db'),plaintext)
    await assert.rejects(read(randomBytes(32),'one/db'))
    await assert.rejects(read(key,'one/media'))
    bytes[14]^=1
    await writeFile(file,bytes)
    await assert.rejects(read(key,'one/db'))
    await writeFile(file,bytes.subarray(0,10))
    await assert.rejects(read(key,'one/db'))
})

test('media restore requires all files in order with exact checksums',async()=>{
    const digest=s=>createHash('sha256').update(s).digest('hex')
    const files=[[1,3,digest('a\nb')],[5,0,digest('')]]
    const verify=s=>verifyFiles(Readable.from([...Buffer.from(s)].map(n=>Buffer.from([n]))),files)
    await verify('1 3\na\nb5 0\nEND\n')
    await assert.rejects(verify('1 3\na\nx5 0\nEND\n'))
    await assert.rejects(verify('1 3\na\nbEND\n'))
    await assert.rejects(verify('5 0\nEND\n'))
    await assert.rejects(verify('1 3\na\nb5 0\nEND\nextra'))
})
