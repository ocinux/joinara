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
6. New guest photo uploads are written to local private storage first, then uploaded to the configured Drive folder with a stable upload key.
7. If Drive fails, the photo stays safely in local storage and the guest sees a fallback notice.

OAuth state and PKCE verifier are stored in the authenticated session and checked on callback. Callback routes require owner login. Owner A cannot see or change Owner B's connection, event, or media.

## Disconnecting and deleting

`Putuskan Google Drive` revokes the refresh token at Google when reachable, deletes Joinara's stored token, and moves that owner's Drive-selected events back to local storage. Files already in Drive are not deleted.

Deleting a photo in Joinara removes the local private file; it does not delete the Drive copy. Drive deletion requires a separate explicit policy and confirmation flow.

## Verification

Local tests mock Google endpoints and require no real Google account:

```bash
php artisan test --filter='GoogleDrive|EventTemplateUpgrade|UploadValidation|PrivacyGate'
```

Manual live check: configure the environment above, run `php artisan serve --port=8000`, connect Drive from an event storage page, press `Tes upload file kecil` and confirm `joinara-test-*.txt` appears in the configured Drive folder. Then select Google Drive and upload a photo through the guest invitation link. Confirm the media row has `drive_file_id` set.
