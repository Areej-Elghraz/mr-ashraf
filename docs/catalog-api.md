# Supplier catalog PDF — public API (S7 / S7.1)

A visitor can download a supplier's catalog as a PDF. The PDF is generated **on demand** (the
first request after the catalog content changed starts a generation; the generator handles
about one catalog per minute, so the wait depends on how many are queued — no time is
guaranteed) and is **never served stale**: every download recomputes the catalog content and
is refused while the stored PDF does not match it.

No account is needed. Transport is plain REST with **Smart Polling** (no WebSocket / SSE). The
backend owns every business decision; the frontend follows `action` and never computes
eligibility, retry permission or generation policy itself.

| Purpose | Method and path | Cost | Rate limit (per IP + supplier / per IP, per minute) |
|---|---|---|---|
| Eligibility (show the button?) | `GET /api/v1/public/suppliers/{supplier}/catalog/eligibility` | one read of the catalog data, read-only | 30 / 120 |
| Request / prepare | `POST /api/v1/public/suppliers/{supplier}/catalog` | computes the catalog content | 6 / 20 |
| Status (polling) | `GET /api/v1/public/suppliers/{supplier}/catalog` | cheap, read-only | 120 / 240 |
| Download | `GET /api/v1/public/suppliers/{supplier}/catalog/download` | computes the catalog content, streams the PDF | 10 / 30 |

`{supplier}` is the numeric Supplier id. Both limits apply: the first per client IP **and**
supplier, the second per client IP across all suppliers. These four routes have **only** these
limits: they do not use or consume the general public read budget (120 requests per minute per
client IP, shared by the other public routes — `docs/frontend-api/08-errors-and-shared-rules.md`).

## Common rules

- A Supplier that does not exist, is hidden or deleted answers **404** on all four endpoints
  (`{"success": false, "message": "المورد غير متاح.", "errors": {}}`).
- Every response has `Cache-Control: private, no-store`. Never cache any of them.
- **429** (rate limit): `{"success": false, "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.", "errors": {"retry_after_seconds": 42}}`
  plus `Retry-After: 42`.
- **500** (unexpected): `{"success": false, "message": "حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.", "errors": {}}` — never any detail.
- The Arabic `message` of the envelope is the safe text to show. `reason_code` is a stable code
  for the frontend's own logic or wording; never parse `message`.
- `Retry-After` is also sent with `action: poll` (= `poll_after_seconds`) and with
  `action: stop` when a wait is known (= `retry_after_seconds`). Cross-origin JavaScript cannot
  read it (not exposed via CORS): **use the JSON fields**.

## Eligibility

```json
// 200
{"success": true, "message": "يمكن طلب كتالوج هذا المورد.", "data": {"eligible": true, "reason_code": null}}

// 200
{"success": true, "message": "لا يتوفر عدد كافٍ من المنتجات لإنشاء كتالوج لهذا المورد.",
 "data": {"eligible": false, "reason_code": "not_enough_products"}}

// 200
{"success": true, "message": "الكتالوج غير متاح لهذا المورد حالياً.",
 "data": {"eligible": false, "reason_code": "missing_required_images"}}

// 200
{"success": true, "message": "خدمة الكتالوج غير متاحة حالياً.",
 "data": {"eligible": false, "reason_code": "temporarily_unavailable"}}
```

`eligible: true` means the supplier passes every catalog requirement **now**: visible and not
deleted; at least **8** publicly eligible products; a supplier logo (the supplier catalog cover is
optional: without one the approved default cover is used); an image for every parent category in
the catalog (it is the TOC thumbnail and the category cover page); at least one image per product; every
required image file present with a valid stored path; the catalog feature enabled and the
renderer configured. It is a snapshot, **not** a promise that a PDF exists or that generation
will succeed (an image can still fail to process): POST and download check everything again.

A renderer pause or an exhausted daily render budget does **not** make a supplier ineligible —
a current stored PDF can still be downloaded, and a new request waits in the queue (POST then
answers `delayed`).

Call it once when the supplier page loads: `eligible: false` → hide the button. It is not
part of the supplier list / details responses.

## Catalog state (POST, status, download)

`data` always has these keys (null when not applicable):

```json
{"state": "queued", "action": "poll", "reason_code": null, "poll_after_seconds": 5,
 "retry_after_seconds": null, "download_url": null, "catalog": null}
```

| `state` | Frontend view | `action` |
|---|---|---|
| `ready` | Ready | `download` |
| `queued`, `generating` | Preparing | `poll` |
| `delayed` | Failed view: "return later" (the request stays recorded, generation continues) | `stop` |
| `failed` | Failed | `stop` while the cooldown runs (`retry_after_seconds`), then `request` |
| `unavailable` | Unavailable (hide the button) | `stop` |
| `not_requested` | show the button (nothing pending) | `request` |

| `reason_code` | With | Meaning | `message` |
|---|---|---|---|
| `not_enough_products` | eligibility, `unavailable` | fewer than 8 publicly eligible products | لا يتوفر عدد كافٍ من المنتجات لإنشاء كتالوج لهذا المورد. |
| `missing_required_images` | eligibility, `unavailable` | a required cover / image is missing or invalid | الكتالوج غير متاح لهذا المورد حالياً. |
| `not_eligible` | `unavailable` from status | not eligible (status does not know the detail) | الكتالوج غير متاح لهذا المورد حالياً. |
| `temporarily_unavailable` | eligibility, `unavailable` | feature off or renderer not configured | خدمة الكتالوج غير متاحة حالياً. |
| `temporarily_unavailable` | `delayed` | renderer paused (rate limit, authentication, daily budget) or the generator is not running | خدمة تجهيز الكتالوج غير متاحة مؤقتاً. يرجى المحاولة لاحقاً. |
| `long_wait` | `delayed` | known queue position or retry wait longer than 10 minutes | تجهيز الكتالوج يستغرق وقتاً أطول من المعتاد. يرجى المحاولة لاحقاً. |
| `generation_failed` | `failed` | generation failed after the backend's own retries | تعذر تجهيز الكتالوج حالياً. يرجى المحاولة لاحقاً. |

Other messages: `ready` الكتالوج جاهز للتحميل. · `queued` / `generating` جاري تجهيز الكتالوج. ·
`not_requested` يرجى طلب الكتالوج.

`catalog` (only with `ready`): `{"pages": 24, "bytes": 6501376, "published_at":
"2026-10-20T08:00:00.000000Z", "file_name": "الرواد للأثاث-كتالوج-mr ashraf.pdf"}` — the real
page count of the PDF and its exact size in bytes (format it yourself, e.g. `24 صفحة · 6.2 MB`).
`download_url` (only with `ready`) is the download endpoint. Show the metadata of the latest
`ready` only; drop it as soon as another state arrives.

### HTTP status per endpoint

| Endpoint | 200 | 202 | 409 |
|---|---|---|---|
| POST | `ready` (verified current), `unavailable`, `failed` | `queued`, `generating`, `delayed` (the request is recorded) | — |
| status | every state | — | — |
| download | the PDF | `queued`, `generating`, `delayed`: the stored PDF was not current or not usable; the current version was requested | `unavailable`, `failed` |

Plus 404 / 429 / 500 as above. A download URL never answers 200 with JSON.

### Envelope of the state responses (also 202 and 409)

Every state response — POST, status and the non-PDF download answers — uses the **success
envelope**, whatever the HTTP status. A `202` or a download **`409` therefore returns
`"success": true`** with the state in `data`; only 404 / 429 / 500 use the error envelope
(`"success": false`, `errors`). Decide by the HTTP status and `data.state` / `data.action`, not by
`success` alone (an HTTP client may still raise the 409 as an error: read its body).

```json
// download 409 while the catalog is unavailable (here: feature off)
{"success": true, "message": "خدمة الكتالوج غير متاحة حالياً.",
 "data": {"state": "unavailable", "action": "stop", "poll_after_seconds": null, "retry_after_seconds": null,
          "reason_code": "temporarily_unavailable", "download_url": null, "catalog": null}}

// download 409 after a failed generation, retry not yet allowed (Retry-After: 1800)
{"success": true, "message": "تعذر تجهيز الكتالوج حالياً. يرجى المحاولة لاحقاً.",
 "data": {"state": "failed", "action": "stop", "poll_after_seconds": null, "retry_after_seconds": 1800,
          "reason_code": "generation_failed", "download_url": null, "catalog": null}}
```

`message` follows the state (see the table above); `Retry-After` is sent whenever a wait is known.

### Examples

```json
// queued (POST 202, Retry-After: 5)
{"state": "queued", "action": "poll", "reason_code": null, "poll_after_seconds": 5, "retry_after_seconds": null, "download_url": null, "catalog": null}

// generating (status 200, Retry-After: 5)
{"state": "generating", "action": "poll", "reason_code": null, "poll_after_seconds": 5, "retry_after_seconds": null, "download_url": null, "catalog": null}

// delayed — long queue or retry wait (POST 202 / status 200, Retry-After: 720)
{"state": "delayed", "action": "stop", "reason_code": "long_wait", "poll_after_seconds": null, "retry_after_seconds": 720, "download_url": null, "catalog": null}

// delayed — renderer paused / daily budget exhausted (POST 202 / status 200, Retry-After: 52200)
{"state": "delayed", "action": "stop", "reason_code": "temporarily_unavailable", "poll_after_seconds": null, "retry_after_seconds": 52200, "download_url": null, "catalog": null}

// ready (POST / status 200)
{"state": "ready", "action": "download", "reason_code": null, "poll_after_seconds": null, "retry_after_seconds": null,
 "download_url": "https://api.example.com/api/v1/public/suppliers/12/catalog/download",
 "catalog": {"pages": 24, "bytes": 6501376, "published_at": "2026-10-20T08:00:00.000000Z", "file_name": "الرواد للأثاث-كتالوج-mr ashraf.pdf"}}

// failed, retry not yet allowed (POST / status 200, download 409, Retry-After: 1800)
{"state": "failed", "action": "stop", "reason_code": "generation_failed", "poll_after_seconds": null, "retry_after_seconds": 1800, "download_url": null, "catalog": null}

// failed, retry allowed (POST / status 200, download 409)
{"state": "failed", "action": "request", "reason_code": "generation_failed", "poll_after_seconds": null, "retry_after_seconds": null, "download_url": null, "catalog": null}

// content changed since the PDF was made (download 202, Retry-After: 5)
{"state": "queued", "action": "poll", "reason_code": null, "poll_after_seconds": 5, "retry_after_seconds": null, "download_url": null, "catalog": null}

// not eligible (POST 200, download 409)
{"state": "unavailable", "action": "stop", "reason_code": "not_enough_products", "poll_after_seconds": null, "retry_after_seconds": null, "download_url": null, "catalog": null}
```

## POST — request the catalog

Only on a **user action** (the catalog button, or the retry button). Repeated requests for the
same content never start a second generation and never move a pending one back in the queue,
so a repeated click is harmless — but the frontend never POSTs on its own.

## GET — status (Smart Polling)

Always **200** (or 404 / 429). Read-only: it never starts, retries or repairs anything. Its
`ready` is a hint — the catalog data may have changed since the PDF was made; the download
decides.

How the backend chooses for a pending catalog: the **known minimum wait** is the retry backoff
or the renderer pause (both exact), plus one minute per catalog ahead in the queue (a lower
bound). Above **600 s** it answers `stop` (`delayed`); otherwise `poll` with
`poll_after_seconds` = that wait, at least 5 and at most 30. It also answers `stop`
(`temporarily_unavailable`) when the generator shows no activity for 3 minutes while work is
due; after a renderer pause ends the generator always gets those 3 minutes to resume first.

## GET — download

The 200 response is the PDF: `Content-Type: application/pdf`, exact `Content-Length`,
`Content-Disposition: attachment; filename=mr-ashraf-catalog.pdf; filename*=utf-8''…`,
`Accept-Ranges: none`. Range requests are not supported: always the whole file. File name:
`{supplier name}-كتالوج-mr ashraf.pdf` (unsafe characters removed); the ASCII fallback is
`mr-ashraf-catalog.pdf`.

- **Browser navigation / `<a href>`** (recommended for large PDFs: the browser streams it and
  uses the UTF-8 file name). Navigate only after `state=ready`; a rare 202 / 409 would show a
  JSON page, so prefer the next option when that matters.
- **`fetch`** → check `response.status === 200` and `Content-Type` → save the blob. Cross-origin
  JavaScript cannot read `Content-Disposition`: name the file with `catalog.file_name` from the
  last `ready` state.
- Mobile apps (no CORS) can read all headers.

## Frontend rules

```
page load:     GET eligibility → eligible = false: hide the button (stop)
                                 eligible = true:  show the button

on click:      started = now, downloads = 0, statusFailures = 0
               POST → handle(response)
               POST network error → GET status once → handle(response),
                                    but treat action = request as "show the button" (no new POST)

handle(state) by action:
  download → GET download, downloads += 1
               200       → save the PDF, done
               202       → if downloads < 3: schedule poll, else stop with the message
               409 / 404 → stop with the message
  poll     → schedule poll
  request  → stop polling; show the button (state = failed: as a retry button with the message;
             not_requested: "please request again"). NEVER POST automatically.
  stop     → stop; show the message; if retry_after_seconds is given, keep the button disabled
             until then (if the page stays open)

schedule poll:
  floor = 5 s during the first 60 s, 10 s until 180 s, then 20 s (since `started`)
  wait  = max(poll_after_seconds, floor) × random(1.0 … 1.25)     upward-only jitter:
                                                                  never earlier than the backend asks
  one request at a time: start the next timer only after the previous response
  stop 10 minutes after `started`, even if the backend still says poll: show
    "still preparing — please come back later" (generation continues on the server;
    a later click usually answers ready at once)
  stop when the user leaves the page (clear the timer)

  GET status → handle(response)
  429           → wait max(errors.retry_after_seconds, wait), then continue (counts toward 10 min)
  network error → retry GET status only, same schedule; stop after 3 failures in a row
```

The 10-minute frontend window, the backend's worker lease (10 min), its retry backoffs
(1 / 5 / 15 min, 4 attempts) and the failed cooldown (1 hour) are independent. Closing the page
loses nothing: no visitor state is stored anywhere. On return, a click POSTs again, which
joins the pending generation or answers `ready` at once.

`not_requested` can follow a successful POST only rarely: the PDF just made stopped being valid
(a Featured start / end, a membership anniversary or the new year passed), its stored file
became unusable, or a concurrent request was being recorded at that moment. The next user click
handles it.

Bounds that hold even if a client misbehaves: status and eligibility have no side effects;
requests for the same content are coalesced; a catalog whose content keeps changing during
generation ends as `failed` with a cooldown; a missing stored file is regenerated at most once
per 10 minutes per supplier; the daily render budget and the rate limits cap the rest.

## Guarantee

A served PDF is exactly the catalog of the supplier's content as read from one consistent
database snapshot taken during that download request (products, prices, images, categories,
Featured state, membership years and the Cairo calendar year at that moment). A change
committed after that snapshot — milliseconds before the first byte, or during a long
download — is not reflected in that file; the next download sees it. Stored PDFs are private
files: there is no public URL and no way to reach one supplier's file through another.
