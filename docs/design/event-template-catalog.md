# Joinara Event Types & Template Catalog

Status: design handoff, no app implementation.

## Product direction

Joinara is an event memory space: invitation and event details before the event, RSVP during preparation, then guest photo collection and owner-managed memories. Wedding stays strongest visual category, but event model must not force wedding language.

## Event types

| ID | Label UI | Use case | Default tone |
|---|---|---|---|
| `wedding` | Pernikahan | Akad, resepsi, lamaran | Hangat, romantis |
| `birthday` | Ulang Tahun | Anak, dewasa, milestone | Ceria, personal |
| `corporate` | Acara Perusahaan | Gathering, launching, seminar | Rapi, profesional |
| `community` | Komunitas | Reuni, pengajian, arisan, organisasi | Akrab, inklusif |
| `concert` | Konser & Pertunjukan | Musik, pentas, festival kecil | Berani, energik |
| `other` | Acara Lainnya | Event yang belum punya kategori | Netral, fleksibel |

`event_type` is machine ID. UI labels are Bahasa Indonesia. Event type changes default copy/template only; it must not delete event data or media.

## Template catalog v1

Template is a presentation preset, not a separate event type. Each template has stable ID, compatible event types, preview asset, tokenized color/font/layout values, and short description.

| ID | Name | Visual intent | Best for |
|---|---|---|---|
| `sagara` | Sagara Minimal | Cream, ink, terracotta accent; editorial whitespace; calm image-first layout | Wedding, birthday, community |
| `melati` | Melati Nusantara | Warm ivory, sage, terracotta; subtle botanical motif; respectful cultural warmth | Wedding, community |
| `senja` | Senja Ceria | Soft peach, butter yellow, rounded cards; playful but not childish | Birthday, community |
| `ruang` | Ruang Bersama | Neutral cream, ink, muted blue accent; agenda and location easy to scan | Corporate, community |
| `gema` | Gema Panggung | Ink base, warm orange accent, bold type, poster-like hero; high contrast | Concert |
| `arsip` | Arsip Acara | Paper-like neutral palette, timeline and photo-led blocks; understated memory feel | Other, corporate, community |

### Template rules

- Owner selects one template while creating/editing event. Default is `sagara` for backward compatibility.
- Show only templates compatible with selected `event_type`; `other` shows `sagara` and `arsip`. Compatibility matrix is defined by the catalog table above.
- Selection uses preview cards with radio semantics: image preview, name, one-line intent, `Pilih template` state.
- Template selection changes presentation tokens, not event fields, media, RSVP, guest list, or token URL.
- Existing events without template value render `sagara`; migration must not require manual owner action.
- No free-form CSS, uploaded theme files, arbitrary fonts, or per-event JavaScript in v1.
- Preview uses fictional data and clearly labels `Contoh tampilan`.

## Owner flow

1. Choose event type.
2. Choose template from filtered preview cards.
3. Enter event details.
4. Preview invitation before save.
5. Save; owner can change template later without changing URL.

States: default, loading preview, selected, incompatible/hidden, validation error, save error, empty fallback. On preview asset failure, retain card size and show `Pratinjau belum tersedia`; selection remains possible only if template metadata is valid.

## Copy

- Section heading: `Pilih suasana acara`
- Helper: `Pilih tampilan yang paling cocok. Anda bisa menggantinya nanti.`
- Event type label: `Jenis acara`
- Template label: `Tampilan undangan`
- Preview badge: `Contoh tampilan`
- Selected: `Dipilih`
- Action: `Gunakan tampilan ini`
- Save success: `Tampilan acara diperbarui.`
- Incompatible: `Tampilan ini belum tersedia untuk jenis acara tersebut.`
- Generic preview error: `Pratinjau belum tersedia. Coba lagi.`

## Accessibility and responsive requirements

- Native radio group or equivalent semantic group with one selected value; visible label above group.
- Preview card target ≥44px on coarse pointer; keyboard focus visible; no color-only selection cue.
- Meaningful alt: `Pratinjau template Sagara Minimal`; decorative motif `alt=""`.
- One-column cards at 360px; no horizontal page overflow; cards preserve aspect ratio while loading.
- Reduced motion disables spatial preview animation.

## Acceptance criteria

- [ ] Owner can select each supported event type and sees Indonesian labels.
- [ ] Template catalog shows all six named templates with preview, intent, compatibility, and selected state.
- [ ] Incompatible templates are hidden or clearly disabled; server validates compatibility too.
- [ ] Existing event with null/unknown template renders `sagara` without data loss.
- [ ] Changing template preserves event token, RSVP, guests, media, and event details.
- [ ] Public invitation copy/layout follows selected event type and template without wedding-only labels for non-wedding events.
- [ ] Preview and selection work at 360px, keyboard-only, and touch target ≥44px.
- [ ] Preview failure has visible text fallback and does not collapse card layout.
