# Template + Storage Implementation Handoff

## Scope

This handoff covers event type/template selection and future Google Drive storage direction. It does not implement app code, OAuth, Google API calls, or merge any branch.

## Required design files

- `docs/design/event-template-catalog.md`
- `docs/design/google-drive-storage-direction.md`
- `docs/design/template-storage-handoff.md`

## Implementation order

1. Keep current local private storage and event/media behavior unchanged.
2. Add event type/template persistence and owner selection.
3. Add preview and public copy variants by event type.
4. Run owner isolation, accessibility, responsive, and migration tests.
5. Treat Google Drive as separate P2 spike and PR after OAuth ownership decision.

## Minimum template data contract

```text
id: stable slug
name: Indonesian display name
compatible_event_types: list
preview_asset: local trusted asset path
description: short Indonesian intent
status: active|retired
```

No arbitrary HTML, CSS, font URL, JavaScript, or user-uploaded template code.

## Cross-feature acceptance

- Event type labels and selected template survive refresh and edit.
- Non-wedding event pages do not force `pasangan`, `pengantin`, `akad`, or wedding-only copy.
- Legacy events default safely to `wedding` + `sagara` when no value exists.
- Template changes do not change event token, RSVP, guest list, media, check-in, or owner.
- Local storage works without Drive credentials or network access.
- Drive is never advertised as live until setup, security, quota, revoke, and recovery tests pass.

## Decisions needed before implementation

- Confirm six event types and six template IDs.
- Confirm whether event type can change after creation; recommendation: yes, with copy/template re-preview and no data deletion.
- Confirm whether owner may pick incompatible template; recommendation: no.
- Confirm Google Drive owner/event connection model.
- Confirm local fallback and deletion/retention policy.
