param([switch] $Setup, [switch] $Check)
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath (Split-Path -Parent $PSScriptRoot)
$base = Join-Path $PWD '.tools\moodle-build'
$php = Join-Path $PWD '.tools\php\php.exe'
$site = Join-Path $base 'moodle'
$archive = Join-Path $base 'moodle-5.3.2.tgz'
$phpOptions = @('-d','extension=pgsql','-d','extension=sodium','-d','extension=exif','-d','max_input_vars=6000','-d','memory_limit=512M','-d','zend_extension=opcache','-d','opcache.enable_cli=1')
if (!(Test-Path $php)) {throw 'The local PHP 8.4 runtime in .tools\php is required.'}
if ($Setup) {
    New-Item -ItemType Directory -Force -Path $base | Out-Null
    if (!(Test-Path $archive)) {
        curl.exe --fail --location --retry 2 --output $archive https://download.moodle.org/download.php/direct/stable503/moodle-5.3.2.tgz
    }
    if ((Get-FileHash $archive).Hash -ne '69ba3599264548129277efa3cc1a728c866d05e6ed67d810b4c04f2986b6d9ce') { throw 'Moodle archive checksum mismatch.' }
    if (!(Test-Path "$site\admin\cli\install_database.php")) {
        tar.exe -xzf $archive -C $base
        if ($LASTEXITCODE) {throw 'Extraction failed.'}
    }
    if (!(Test-Path "$site\vendor\autoload.php")) {
        & $php @phpOptions composer.phar install --working-dir=$site --no-dev --no-plugins --no-scripts --no-interaction --prefer-dist --optimize-autoloader
        if ($LASTEXITCODE) {throw 'Moodle dependencies could not be installed.'}
    }
    foreach ($name in @('root-key','learning-key','admin-key')) {
        $file = Join-Path $base $name
        if (!(Test-Path $file)) {
            if (Test-Path "$base\installed") {throw 'Missing local key. Recover the original key before continuing.'}
            $bytes = New-Object byte[] 32
            [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
            $value = [BitConverter]::ToString($bytes).Replace('-','').ToLowerInvariant()
            if ($name -eq 'admin-key') {$value = 'Learn!9'+$value}
            [System.IO.File]::WriteAllText($file,$value)
        }
    }
    New-Item -ItemType Directory -Path "$base\data" -Force | Out-Null
    if (!(Test-Path "$site\config.php")) {Copy-Item -LiteralPath 'docker\moodle-local\config.php' -Destination "$site\config.php"}
    docker compose -p lms2-learning -f docker-compose.learning.yml up -d --build --wait --wait-timeout 110
} else {
    docker compose -p lms2-learning -f docker-compose.learning.yml up -d --no-build --wait --wait-timeout 110
}
if ($LASTEXITCODE) { throw 'The practice database is unavailable.' }
if ($Setup) {
    if (!(Test-Path "$base\installed")) {
        & $php @phpOptions docker/moodle-local/setup.php install
        if ($LASTEXITCODE) {throw 'Moodle installation failed.'}
        New-Item -ItemType File -Path "$base\installed" | Out-Null
    }
    & $php @phpOptions docker/moodle-local/setup.php courses
    if ($LASTEXITCODE) {throw 'Course setup failed.'}
}
if (!(Test-Path "$base\installed")) {throw 'Run bin\learning.ps1 -Setup first.'}
if ($Check) {
    & $php @phpOptions docker/moodle-local/verify.php
    if ($LASTEXITCODE) {throw 'Check the two practice courses, roles and enrolments.'}
}
if (!(Get-NetTCPConnection -LocalPort 8093 -State Listen -ErrorAction SilentlyContinue)) {
    $webOptions = $phpOptions + @('-S','127.0.0.1:8093','-t','public')
    Start-Process -FilePath $php -WorkingDirectory $site -WindowStyle Hidden -ArgumentList $webOptions -RedirectStandardError "$base\server.log" -RedirectStandardOutput "$base\server-output.log"
    Start-Sleep -Seconds 2
}
$result = curl.exe -fsSL --max-time 65 http://localhost:8093/login/index.php
if ($LASTEXITCODE -or !($result -match 'LMS2 Practice')) {throw 'Practice site did not respond. See .tools\moodle-build\server.log.'}
Write-Output 'Moodle practice site is running at http://localhost:8093'
if (!$Check) {Start-Process 'http://localhost:8093'}
