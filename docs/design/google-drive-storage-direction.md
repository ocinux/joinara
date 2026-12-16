# Google Drive Storage Direction

Status: design/research handoff. Google Drive is P2 and must not block local MVP. No OAuth, token, secret, or API implementation in this document.

## Boundary

### Current MVP default

- Storage: private local disk (`storage/app/private`) for uploaded media.
- Database: SQLite stores event/media metadata, never Google credentials.
- Public URL must not expose local path; private preview/download requires owner authorization.
- Backup: copy SQLite database and private media folder while app is idle; owner controls retention/deletion.

### Future Google Drive adapter

Google Drive is an optional per-owner storage destination, not global application storage. One event may use one destination only in v1. Existing local media stays local until explicit migration; connecting Drive does not silently move or delete files.

Drive must store under a user-selected folder. Suggested structure:

```text
<Owner-selected Joinara folder>/
  <Event slug or stable event ID>/
    originals/
    thumbnails/
    exports/
```

Use stable event ID in internal mapping; display event name only as folder label. Sanitize folder names. Never store access tokens in SQLite, `.env`, docs, logs, media metadata, or URLs.

## Owner setup flow

1. Owner opens `Pengaturan penyimpanan` from authenticated dashboard.
2. Selects `Penyimpanan lokal` or `Google Drive`.
3. If Drive: sees plain-language scope and privacy notice before connect.
4. OAuth consent occurs on Google, not in a custom password field.
5. Owner chooses or creates a destination folder.
6. Joinara shows connected account email (masked where appropriate), folder name, status, last sync, and `Putuskan` action.
7. New uploads use selected destination only after connection is healthy.

### States and copy

| State | Copy |
|---|---|
| Local default | `Penyimpanan lokal aktif` / `File tersimpan di perangkat ini.` |
| Not connected | `Google Drive belum terhubung` / `Hubungkan tanpa membagikan kata sandi Anda.` |
| Consent | `Joinara hanya meminta akses ke folder yang Anda pilih.` |
| Connected | `Google Drive terhubung` / `Folder: [nama]` |
| Syncing | `Menyiapkan penyimpanan...` |
| Sync error | `Penyimpanan belum siap. File baru tetap memakai penyimpanan lokal.` |
| Revoked/expired | `Akses Google Drive berakhir. Hubungkan kembali atau lanjutkan dengan penyimpanan lokal.` |
| Disconnect | `Putuskan Google Drive? File yang sudah tersimpan tetap berada di Drive.` |

## Configuration boundary

### Safe to configure per event

- Destination mode: local or connected Drive.
- Selected Drive folder ID, encrypted/tokenized outside ordinary event fields.
- Whether new originals and thumbnails sync; default originals yes, thumbnails optional.
- Sync status and last successful transfer timestamp.

### Not configurable by owner in v1

- OAuth client ID/secret, scopes, redirect URLs, encryption keys.
- Arbitrary Drive API endpoints or service accounts.
- Public sharing permissions; default `restricted`.
- Global root folder owned by another account.
- Silent migration, deduplication policy, or automatic deletion.

## Privacy and failure decisions

- Ask only minimum Drive scope needed for selected folder. Confirm exact scope in UI and privacy page.
- Never make media public by default. A guest-facing approved gallery must use Joinara authorization, not Drive public links.
- Upload transaction is pending until Drive confirms file creation. On timeout, preserve local copy and show retry state; never report success without confirmed destination.
- If Drive disconnects, new uploads fall back to local only if owner explicitly enabled fallback; otherwise block with clear error. Default recommendation: local fallback ON for pilot, with visible notice.
- Disconnect revokes future access only; it does not delete Drive files. Deletion sync requires a separate, explicit policy and confirmation.
- Rate limits, quota errors, duplicate retries, network loss, and revoked consent need deterministic status and retry-safe IDs.

## Exact implementation file plan

When approved, Fullstack should add only the minimum:

- `config/filesystems.php` — named `local_private` and future Drive adapter settings; no secrets committed.
- `.env.example` — placeholder OAuth client config names only, no values.
- `database/migrations/*_add_storage_destination_to_events.php` — destination mode, provider reference, folder reference, sync status/timestamps; encrypted fields where applicable.
- `app/Models/Event.php` — guarded/fillable fields and casts.
- `app/Models/StorageConnection.php` — owner-scoped connection metadata; never expose tokens.
- `app/Services/Storage/StorageAdapter.php` — only after a second implementation exists; local adapter remains default.
- `app/Services/Storage/LocalStorageAdapter.php` — preserve current private disk behavior.
- `app/Services/Storage/GoogleDriveStorageAdapter.php` — OAuth/API calls, retry-safe upload, quota/error mapping; separate PR.
- `app/Http/Controllers/StorageSettingsController.php` — authenticated owner routes only.
- `resources/views/storage/settings.blade.php` — states and consent copy above.
- `routes/web.php` — named auth routes; no public Drive routes.
- `tests/Feature/StorageSettingsTest.php` — owner isolation, CSRF, connect/disconnect, fallback, revoked/failed sync.
- `tests/Unit/GoogleDriveStorageAdapterTest.php` — mocked API only; no real credentials.
- `docs/ops/google-drive-setup.md` — OAuth console setup, redirect URL, scopes, privacy, backup, revoke/delete procedure.

Do not add these files until founder approves P2 scope and OAuth account ownership.

## Acceptance criteria for future implementation

- [ ] Local storage remains default and all current media flows pass unchanged when Drive is absent.
- [ ] Owner A cannot view/change Owner B's connection, folder reference, or media.
- [ ] OAuth tokens never appear in HTML, logs, URLs, DB plaintext, tests, or error messages.
- [ ] Drive scope and selected folder are shown before consent; public sharing is off by default.
- [ ] Connect, reconnect, revoke, quota error, timeout, duplicate retry, and disconnect have visible states.
- [ ] A confirmed Drive upload has a stable idempotency key; retry does not create duplicate files.
- [ ] Failed Drive upload never loses local source or falsely reports success.
- [ ] Disconnect does not delete existing Drive files; destructive deletion needs separate confirmation.
- [ ] No Google account or credentials are needed to run local MVP tests.
- [ ] Setup and recovery steps exist in `docs/ops/google-drive-setup.md` before release.

## Open risks / decisions

1. Founder must choose OAuth project/account owner and whether Drive connection belongs to owner or event.
2. Confirm fallback policy: recommended local fallback ON with visible status.
3. Confirm whether thumbnails sync; recommended originals required, thumbnails optional/rebuildable.
4. Confirm retention/deletion semantics across local and Drive copies.
5. Google API quota, consent verification, token encryption, and revocation need a separate technical spike.
6. Do not promise Google Drive support on landing until adapter passes security and recovery tests.
