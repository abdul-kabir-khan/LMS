# Local recovery and practice site

## Scope

This Windows demonstration uses Node.js 22 or later, Docker Desktop, the two LMS2 Compose files and the local PHP runtime. The backup covers the institute PostgreSQL database and the bytes for each record in the files table. Protect the existing application environment and its application key separately. The practice Moodle database, its uploaded content, external services, local test mail and untracked objects are outside this archive.

## Backup and rehearsal

1. Run **Backup LMS2.cmd** or `node bin/backup.mjs create` in the project folder. The normal launcher also runs `node bin/backup.mjs daily` once per UTC day when opened. There is no automatic deletion. Check available disk space.
2. The utility streams the database dump and files through AES-256-GCM with separate nonces. The local key defaults to `%USERPROFILE%\.lms2\recovery.key`. Keep that binary file in private key storage. Encrypted folders default to `%USERPROFILE%\LMS2 Backups`. Keep copies on a separate device. Losing the key prevents recovery.
3. Every completed backup first passes authentication, a restore into a temporary PostgreSQL 16 container with no network and a SHA-256 comparison against the restored file records. An incomplete run leaves a folder ending in `.partial`. Repeat when uploads are idle if files changed during capture. Older completed backups remain intact.
4. Run `node bin/backup.mjs verify` for the latest archive or append a backup folder name. To rehearse on another device, preinstall the PostgreSQL 16 Alpine image and set `LMS2_BACKUP_DIR` and `LMS2_BACKUP_KEY_FILE` to the restored locations.
5. An authorized operator can run `node bin/backup.mjs recover BACKUP_FOLDER_NAME NEW_DIRECTORY` into a new, access-restricted location. This writes a **plaintext** database.dump and files named by numeric file ID. Restore into a new empty staging database using pg_restore. Map the recovered files to the disk and object key in each restored files row. Keep mail, payments, Moodle and workers disabled until the operator has compared balances, receipt downloads, certificates and sample sign-ins. Do not overwrite a working installation.

A local copy does not address device loss. Production requires independent encrypted storage, a key custodian, scheduled snapshots, retention and a full application recovery drill.

## Moodle practice installation

On the prepared Windows machine, use **Start Moodle Practice.cmd**. Initial setup uses `powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File bin\learning.ps1 -Setup -Check` from the project folder. The script verifies the pinned [Moodle 5.3.2 release](https://download.moodle.org/releases/latest/), installs its Composer dependencies, builds a separate PostgreSQL 18 database and creates two practice courses. It expects the project-local PHP 8.4 installation with pgsql, exif and sodium available, Composer in the project root and the local ims/app:dev image. The practice database uses the lms2-learning Compose project on loopback port 5443. The web server uses port 8093. Keep .tools/moodle-build private and retain the Docker data volume. No credentials belong in source control.

The setup creates local learner and instructor accounts, assigns them to both courses and adds one exercise to each. Running setup again leaves existing passwords, course edits and suspended enrolments in place. Keep all files ending in -key private. Run `powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File bin\learning.ps1 -Check` to check both active enrolments, course editing permissions, exercise visibility and completion against Moodle's activity and grade service functions. This runs inside the practice site and does not test network authentication. A deliberately suspended practice account will fail that check until restored.

The built-in PHP server is for local practice. Live course access requires a separate HTTPS site with the approved OIDC and REST configuration, role IDs, course mappings, background tasks and a service account. Keep MOODLE_PORTAL_URL unset until the site is approved. The student link sends only the mapped course number. Moodle must authenticate the visitor and authorize each course.
