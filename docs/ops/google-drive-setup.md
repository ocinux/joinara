# Google Drive OAuth Setup

Status: runtime OAuth for owner-level Google Drive storage. Local private storage remains the default for every event.

## Server configuration

Set these variables in the deployment environment (never commit them, and do not put secrets in `.env.example` or docs):

```text
APP_URL=http://localhost:8000
GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
GOOGLE_DRIVE_CLIENT_ID=<oauth-web-client-id>
GOOGLE_DRIVE_CLIENT_SECRET=<oauth-web-client-secret>
GOOGLE_DRIVE_FOLDER_ID=1_EUN6WWu2Kmxx_hhr5A8oF5s4gwC0Mqy
```

`GOOGLE_DRIVE_CLIENT_SECRET` must live in the secret vault or server environment, never in source control. `APP_KEY` must remain stable after connecting; rotating it makes stored refresh tokens unreadable.

## Google Cloud Console

1. Enable Google Drive API for the project.
2. Configure OAuth consent screen. For local testing keep the app in testing mode and add the owner account as a test user.
3. Add scopes: `openid`, `email`, and `https://www.googleapis.com/auth/drive.file`.
4. Create OAuth client ID of type Web application.
5. Add Authorized redirect URI exactly `http://localhost:8000/auth/google/callback` for local development. Google rejects `https://joinara.test` for this flow; localhost is the supported local setup.
6. For production, use the HTTPS app URL and register the matching `https://<domain>/auth/google/callback`, then update `APP_URL` and `GOOGLE_REDIRECT_URI` together.
7. Keep the target Drive folder restricted (not public). The owner must authorize with the Google account that can write to the folder.

## Owner flow

1. Owner signs in to Joinara and opens an event's storage page.
2. Owner selects `Hubungkan Google Drive` and approves Google consent.
3. Joinara stores an encrypted refresh token per owner; access tokens stay in memory only.
4. Owner can press `Tes upload file kecil` to create one non-sensitive `joinara-test-*.txt` file in the configured folder without touching event photos or data.
5. Owner selects `Google Drive` as the event's storage destination and saves.
6. Guest photo uploads always land in private local storage as `pending`. Pending photos are never copied to Drive, even when the event uses Google Drive.
7. When the owner approves a photo, Joinara uploads that approved copy to the configured Drive folder with a stable upload key in `appProperties` and stores `drive_file_id`. Before an upload or retry, Joinara searches the folder for that same event ID + upload key. If a previous attempt created the file before timing out, Joinara reuses that remote file ID instead of creating a duplicate. If the create response is ambiguous, Joinara also reconciles immediately after the error.
8. If the approval upload fails, the photo stays approved in local storage and the owner sees an error notice. Local storage remains the fallback; retrying later reconciles any remote copy first.
9. Deleting or rejecting an approved photo removes the Drive copy first. If the row has no `drive_file_id` yet, Joinara reconciles by the stable upload key and deletes every matching Drive file, covering a create that succeeded before the response timed out. If Drive is disconnected or deletion fails, the local copy and media row are kept and an error is shown so nothing is orphaned. A Drive 404 is treated as already deleted and local cleanup continues.
10. Photo mutations for the same event (approve, reject, delete, and event delete) use a short event-level lock. A concurrent request is refused with a "sedang diproses" error and changes nothing, so an in-flight upload cannot write a Drive copy after a rejection or deletion.
11. Local file deletion is checked. If private local storage refuses to delete a media file, Joinara keeps the media row (and event, for event deletion), preserves its metadata, and shows an error instead of reporting success. Retry after local storage is healthy again.

OAuth state and PKCE verifier are stored in the authenticated session and checked on callback. Callback routes require owner login. Owner A cannot see or change Owner B's connection, event, or media.

## Disconnecting and deleting

`Putuskan Google Drive` revokes the refresh token at Google when reachable, deletes Joinara's stored token, and moves that owner's Drive-selected events back to local storage. Files already in Drive are not deleted. Reconnect Drive before deleting a media row that has a `drive_file_id`; Joinara will not delete local metadata while the Drive copy cannot be removed.

Test upload files `joinara-test-*.txt` are non-sensitive and can be deleted manually from Drive. They are not tracked in media. Joinara does not expose Drive files through public links; only the owner dashboard serves approved or pending local previews.

## Verification

Local tests mock Google endpoints and require no real Google account:

```bash
php artisan test --filter='GoogleDrive|EventTemplateUpgrade|UploadValidation|PrivacyGate'
```

Manual live check: configure the environment above, run `php artisan serve --port=8000`, connect Drive from an event storage page, press `Tes upload file kecil` and confirm `joinara-test-*.txt` appears in the configured Drive folder. Then select Google Drive, upload a photo through the guest invitation link and confirm it is still pending/local with no Drive copy. Approve it from the owner media queue and confirm the file appears in Drive and the media row has `drive_file_id` set. Delete it and confirm both local and Drive copies are removed.
