# Licencias de Negocio (biz-forms)

A free, Spanish-first WordPress plugin for academy.susociodenegocios.com. It walks business owners through the US filings their business needs, explains every field in Spanish, and produces English forms ready to file. Version 1 covers California, for sole proprietors and married couples.

## Security rules

**Read this before changing anything.** These rules exist so that a breach of the site exposes no applicant data, and so that nothing else on the page can read what users type. Do not relax them without revisiting the decision with the site owner.

### 1. Form answers are never stored

- Answers exist only in the open page's memory (the `answers` object in `assets/js/app.js`).
- They are never sent to the server, and never written to the database, cookies, `localStorage`, `sessionStorage`, IndexedDB or the URL.
- Reloading or leaving the page erases them, after a warning.
- PDFs are filled in the browser and downloaded directly. They are never uploaded or stored.
- **Do not add save, resume, autosave or "email me my form" features.** This includes SSNs, ITINs and dates of birth, but applies to every answer.

The server only ever receives: the acknowledgment (that the user agreed, and when), a filing id with the date when a document is generated, anonymous counts (started, step reached, completed), and problem reports (filing, step, and the comment the user chose to write).

### 2. No third-party scripts on the tool page

On any page containing `[biz_forms]` the plugin:

- dequeues every script except its own,
- sends a Content Security Policy whose `script-src` only allows a per-request nonce, which also blocks scripts that themes or plugins print directly,
- restricts `connect-src` to this site (and the media library origin, for blank PDFs),
- hides the admin bar and disables caching.

Site owners: **do not add analytics, session replay, chat, ads or tag managers to the tool page**, and do not loosen `script-src` or `connect-src` through the `bizforms_csp_directives` filter. Any such script could read what users type.

The PDF library is bundled with the plugin at a fixed version. It is never loaded from a CDN.

### 3. No form values in logs or error reports

- Never `console.log`, `error_log` or report form values, including inside error messages.
- **If you add error tracking (Sentry or similar) later**, it must not run on the tool page, or it must be configured to capture no input values, breadcrumbs or DOM snapshots there.

### 4. Other protections

- Every REST route checks that the user is logged in and sends a valid `wp_rest` nonce (`BizForms\Access::rest_permission`).
- Browser autofill is turned off on every field; SSN and ITIN fields never use `type="password"`.
- Pack text is rendered with `textContent` only, never `innerHTML`.
- Only administrators can upload data packs; uploads are checked for structure and for forbidden words (see below).
- After-filing steps remind users to delete the downloaded PDF once they have filed.

## Legal guardrails

- The tool explains what each question asks, never which answer to choose.
- Users tick a Spanish acknowledgment (not legal or tax advice, not a government agency, the user files and signs) before starting.
- The disclaimer is never added to an official form.
- No government seals or logos.
- **Forbidden words** anywhere in the tool or its data packs: *notario, abogado, asesor legal, garantizado, aprobado* (any gender or plural, any capitalisation or accents). The pack upload rejects any pack that contains them.

## Data packs

All state-specific content lives in one JSON file per state. Adding a state means adding data, not code.

- `data/packs/ca.json` is the bundled California pack (draft, for development).
- An admin can upload a pack under **Licencias → Data packs**. An uploaded pack replaces the bundled one for that state.
- The admin screen warns when a pack's `last_verified` date is more than 6 months old.

### Adding a state

The intake starts by asking for the state, from the full list in `data/us-states.json` (all 50 states and DC, with Spanish names). A state with no pack is shown as "próximamente", and choosing it explains that it isn't covered yet and links to the SBA guide. To add a state, upload its pack (or add `data/packs/xx.json`); no code changes are needed.

### Location: county and city

`jurisdictions.counties` lists the state's counties. After the state, the user picks a county, then says whether the business is inside city limits. If the county has a `cities` list, the user picks the city ("other" is always offered). A county with `"consolidated_city": true` (for example San Francisco) skips the city questions.

Offices for local filings are looked up by filing id:

```json
{ "id": "fresno", "name": "Fresno",
  "offices": { "ca-fbn": { "name": { "es": "Secretario del Condado de Fresno", "en": "Fresno County Clerk" }, "url": "https://..." } },
  "cities": [ { "id": "fresno", "name": "Fresno", "offices": { "ca-business-license": { "name": "...", "url": "https://...", "note": { "es": "...", "en": "..." } } } } ] }
```

A filing marked `county_specific` uses the county's office; one marked `city_specific` uses the city's office, or the county's when the business is outside city limits. Without an office entry, the checklist names the office in general words. The answers `state`, `county`, `city` and `city_status` can also be used in `when` rules.

The street address is not part of the intake. It is asked inside each form that needs it, as the form's own field.

### Federal pack

`data/packs/us.json` holds filings that are the same in every state (the IRS EIN / Form SS-4). Its intake questions and filings are merged into every state's pack; a state pack can override one by using the same id.

### Guided forms

A filing with `"output": "pdf"` and a `fields` list becomes a guided form. Its `source_url` is the https address of the blank official PDF at the agency (see "Blank official forms" below). Until the plugin has a copy, the checklist says the form isn't available yet.

Each field carries the help model from the spec (`label`, `brief`, `expanded`, `official_text`, `official_text_es`, `example`, `validation`), plus:

| Key | Meaning |
| --- | --- |
| `type` | `text`, `textarea`, `choice`, `select`, `date`, `ssn`, `itin`, `ein`, `phone`, `zip`, `state`, `number`, `email` |
| `no_future` | For dates: refuse dates after today |
| `group`, `group_title` | Consecutive fields with the same group share one screen |
| `show_if` | `{ "other_field_or_intake_answer": ["values"] }`; hidden fields use `fixed` or `default` |
| `default` | A value, or `$state_code`, `$state`, `$county` from the intake |
| `share` | Reuses the value in other forms during the same visit (in memory only) |
| `options[].en` | The English text written on the form for that choice |
| `target` | `{ "pdf_field": "...", "template"?, "when"?, "line"?, "line_es"?, "order"? }` or a list of them |

The filing's `outputs` list writes combined values and checkboxes: `{ "pdf_field": "...", "template": "{owner_first} {owner_last}" }`, `{ "pdf_field": "...", "value": "fixed text" }` or `{ "pdf_checkbox": "..." }`, each with an optional `when`. When one checkbox field has several boxes (one per choice), add `"option": "<export value>"` to check the right box.

In templates, `{key}` is a field or intake answer and `{$county}`, `{$state}`, `{$state_code}` come from the location. `{key:initial}` keeps the first letter only (for "middle initial" boxes), and `{key|-}` writes `-` when the answer is empty.

**Shared questions.** The pack's `field_sets` holds named lists of fields. A filing with `"fields_from": ["core", "owners"]` starts with those fields, then its own. The four California FBN filings use this, so they ask the same questions.

**Copy sheets.** A filing with `"output": "copy_sheet"` and a `sheet` list produces an English sheet for an agency website instead of a PDF form:

```json
"sheet": [
  { "section": { "es": "...", "en": "..." }, "when": { ... },
    "rows": [ { "label": "Label on the website (English)", "label_es": "...",
                "template": "{biz_name}" | "value": { "es": "...", "en": "..." },
                "note": { "es": "...", "en": "..." }, "sensitive": true, "when": { ... } } ] }
]
```

A filing's `method` says what kind it is: `pdf` (filled official PDF), `portal` (copy sheet for a website), `mail` (copy sheet for a paper form: the wording says "form" instead of "website", and the done screen links to `url` or, for a county filing, to the user's county or city office) or `info` (no form: the card shows `summary`, `after` as bullet points and a link to `url`).

Sections follow the website's screens. A `sensitive` row prints "type it yourself" instead of a value: the sheet never holds an SSN, ITIN, payment or bank detail. `"screens_verified": false` tells the user the website may show its screens differently; set it to `true` only after a person has walked the website and confirmed the order. `line` and `line_es` label each output on the review screen. `after` lists the after-filing steps, which also go into a separate instructions PDF (with the disclaimer), never onto the official form.

Values are formatted for the English form automatically: dates as MM/DD/YYYY, SSN as 123-45-6789, phone as (559) 555-0123, state codes in capitals. Text must use characters the PDF's standard font can print: Latin letters, accents and ñ are fine.

### Blank official forms

The plugin doesn't bundle government forms, and nobody has to upload them. Once a week (WP-Cron, hook `bizforms_check_templates`) the server downloads each PDF filing's `source_url` and stores it in `wp-content/uploads/bizforms-templates/`. The browser fills that stored copy; it can't fetch agency sites directly.

- **Same file as before:** nothing happens.
- **First download:** goes into use if every PDF field the pack fills is in the file; otherwise it waits for a person.
- **Changed file:** waits as "pending". The copy in use keeps working, and the alert email goes to the address in **Settings**. The **Licencias → Blank official forms** table says whether the field names are the same, changed but still compatible, or missing fields the pack fills. An admin chooses **Use the new version** or **Keep the current version** (that file is then ignored), and can **Roll back** one step.
- **Download fails** (site down, form moved, bot blocking): the copy in use keeps working. The email goes out after two failed weekly checks, or right away if there is no copy yet. **Upload and use** takes the blank PDF by hand, for agencies whose sites block automated downloads.

The field check reads each field's own name from the PDF, so a pack's full names such as `topmostSubform[0].Page1[0].f1_2[0]` are compared by their last part (`f1_2[0]`). When a form's fields change, update the pack's mapping before switching.

Only blank forms are downloaded and stored. Nothing a user types reaches the server, as always. The stored settings hold file names, not full URLs, so the site can move to another address.

### Checklist rules

A filing appears on the checklist when:

- every question in its `when` object has one of the listed answers (or, written `{ "not": [...] }`, none of them; `county` works here too), **and**
- if it has a `when_any` list, at least one entry in that list matches.

`business_type` is answered on its own screen from the pack's `business_types` list; every other question comes from `intake`. An intake option with `"flag": "industry"` shows the industry-license notice with a link to CalGold.

An intake question with a `when` object or a `when_any` list is a follow-up: it is asked only when earlier answers match, with the same rules as filings. For example `"when": { "industry": ["food"] }`, or `"when_any": [{ "sells_goods": ["yes"] }, { "food_type": ["mobile"] }]` to ask when either one matches. When a follow-up stops applying (the user went back and changed an earlier answer), its answer is forgotten.

A `county_specific` filing is filed with the county office in `jurisdictions`, unless the user's city has its own office for that filing (Pasadena, Long Beach and Vernon run their own health departments).

## Development

The plugin has no build step yet: plain PHP and plain JavaScript.

Local test site: LocalWP site `licencias-dev`, with `wp-content/plugins/biz-forms` linked to this repository (a Windows directory junction).

To try it:

1. In the WordPress admin, activate **Licencias de Negocio**.
2. Create a page containing the shortcode `[biz_forms]` and view it while logged in, and again logged out.

## Installing on a live site

Build the zip: on Mac/Linux `tools/build-zip.sh`; on Windows `powershell -File tools\build-zip.ps1` (pass `-Git <path to git.exe>` if git is not on PATH). It writes `releases/biz-forms-<version>.zip` with only the files git tracks (dev files such as `tools/` are left out). Old zips stay in `releases/` for rollback; they are not committed. The Mac script refuses to overwrite an existing version's zip unless you pass `--force`. Bump the version in `biz-forms.php` (both places) for each release, so browsers load the new script.

Before installing, on the live site:

- Take a backup, or confirm the host's automatic backup is recent.
- Note any security or cache plugin and any CDN (Cloudflare, host cache). They matter in the checks below.

Install:

1. **Plugins → Add New → Upload Plugin**, choose the zip, **Install Now**, **Activate**.
2. **Licencias → Settings**: the alert email (blank-form changes) and the signup link shown to logged-out visitors.
3. Create the tool page with the **block editor** and a **Shortcode** block containing only `[biz_forms]`. A page-builder layout (Elementor and similar) may hide the shortcode from the plugin, and then the page's protections don't switch on.
4. To keep the page unannounced: publish it, leave it out of every menu, and set it to "noindex" in the SEO plugin. Don't make it **Private**: WordPress shows private pages only to editors and admins.
5. Visit the site once, wait a minute, and open **Licencias → Blank official forms**: the IRS SS-4 and the San Bernardino and Riverside FBN forms should show "in use". The weekly check runs on WordPress's scheduler, which only runs when someone visits.

Check on the live site (logged in, and once logged out):

- **Logged out:** the page shows the Spanish sign-in message, not the tool.
- **MemberPress:** a free member (not only an admin) can open the page. If MemberPress protects it, adjust its rules.
- **Cache:** exclude the tool page from every page cache and from the CDN. The plugin sends no-cache headers, but some caches ignore them; a cached copy would hold another user's security token.
- **Security headers:** if a security plugin or the host adds its own Content-Security-Policy, the browser applies both, and the tool may not load. Open the browser console on the tool page: a "Content Security Policy" error means that policy must skip this page.
- **The theme:** menus and widgets that need JavaScript won't work on the tool page, by design (no other scripts run there). Everything else should look like the rest of the site.
- Run one form end to end (SS-4 or San Bernardino FBN) and open the PDF on a computer and a phone.

## Status

Done in this skeleton:

- Login + nonce check on every REST route, logged-out message with signup link
- Tool page script stripping and Content Security Policy
- Data pack loading, validation and admin upload, forbidden-word check, 6-month warning
- Acknowledgment, business type, intake and checklist screens (ES/EN toggle, leave-page warning)
- Counts, daily document limit endpoint, "report a problem"

- State, county and city steps; every state listed, packs added as data
- Guided form engine (steps, help model, validation, review, PDF filling with the bundled pdf-lib 1.17.1, instructions PDF)
- Form SS-4 (Rev. December 2026) for sole proprietors and married couples
- FBN: filled PDFs for San Bernardino (mail-in form, rev. 09-01-2026) and Riverside (mail-in packet); copy sheets for Orange (eFBN, online only), Los Angeles (online filing at apps.lavote.gov; the county publishes no blank form) and every other county
- Copy sheets: city business license (all cities), seller's permit (CDTFA), LLC-1 (bizfile), EIN for a single-member LLC (IRS online)
- Los Angeles market (LA, Orange, Riverside, San Bernardino counties): all 174 cities in the city picker, each linked to its own business license page, with a note where the city has no general license; each county's unincorporated-area office

- Weekly download of the blank official forms, with change detection, email alerts, switch / keep / roll back and manual upload
- FBN without home addresses (AB 878, in force since January 1, 2024): no FBN asks where an owner lives. Each registrant gets the business mailing address (Riverside, Orange, Los Angeles and the generic sheet); San Bernardino's form (ARC 221, rev. 09/21/2026) has no address box for an individual registrant, so none is filled. The home address question (`field_sets.residence`) is now used only by the CSLB contractor license
- Industry licenses, with follow-up intake questions:
  - Food: health permit for a restaurant, store, truck or cart (copy sheet); cottage food Class A / B (copy sheet); home meals (MEHKO, explanation). Office, fees and notes for LA, Orange, Riverside and San Bernardino counties, and for Pasadena, Long Beach and Vernon
  - Beauty: salon or barbershop establishment license (copy sheet for BBC form 1020, rev. 3/25/2024); personal license (explanation)
  - Construction: CSLB contractor license (copy sheet for application 13A-1, rev. 01/2026); jobs under $1,000 (explanation)
- Employer registration with the EDD (copy sheet for e-Services for Business), for anyone with employees: due 15 days after paying more than $100 in wages in a quarter. The after-filing steps cover new-hire reports (DE 34), quarterly reports (DE 9 / DE 9C) and workers' comp insurance
- LLC Statement of Information (copy sheet for bizfile): $20, within 90 days, then every 2 years. Agent and management answers carry over from the LLC-1 sheet (`share`)
- San Diego and Imperial counties: all 25 cities in the city picker, each linked to its business license page (Calipatria has no web page; its card gives City Hall's phone), the county FBN office with its fee and filing steps (both file online, so the generic FBN copy sheet applies), the unincorporated-area license office, and the food, cottage food and MEHKO offices. The City of San Diego also has its sidewalk vending permit
- Sidewalk vending (explanation), asked of anyone who sells goods or sells food from a truck, cart or stand: StreetsLA permit in the City of Los Angeles, DEO's Sidewalk Vending Registration Certificate in unincorporated LA County; every other city gets the general city office text
- Central Valley: Fresno, Tulare, Kern and Stanislaus counties. All 43 cities in the city picker, each linked to its business license page (Firebaugh, Parlier, Maricopa and Hughson have no web page; their cards give City Hall's address and phone; a few links open the city's PDF application or forms page). Each county has its FBN office with fee and filing steps (all four take paper filings, so the generic FBN copy sheet applies), the unincorporated-area license office, and the food, cottage food and MEHKO offices. None of the four allows MEHKOs (checked December 2026): Fresno rejected a pilot in July 2026; Stanislaus's food program page says home cooking for sale is limited to cottage foods; Tulare and Kern have adopted no program. Each card points to cottage food instead and gives the office to ask if it changes
- More state licenses (explanation cards with agency, fee, link and steps), statewide:
  - New business types in the `industry` question: auto repair (BAR registration), freight trucking (USDOT, CHP CA number, DMV Motor Carrier Permit), child care (family child care home or child care center, by a `child_care_place` follow-up), landscaping (when a C-27 contractor license is needed; DPR maintenance gardener license if the `pesticides` follow-up is yes), cleaning (Labor Commissioner janitorial registration, only with employees), car wash (Labor Commissioner registration and $150,000 bond), garment work (Labor Commissioner registration), farm labor contractor (state license plus federal registration), tax preparation (CTEC)
  - New "Store" type, plus follow-ups for stores and restaurants: alcohol (ABC license), tobacco (CDTFA retailer license, stores only), selling by weight (county weights and measures scale registration)
  - The city business license card now also reminds about zoning, Certificate of Occupancy, fire and sign permits, and police or sheriff permits

Next:

- EDD, Statement of Information and sidewalk vending, before launch:
  - Walk e-Services for Business and bizfile once to confirm the copy-sheet screens (the EDD sheet follows the DE 1 paper form's order)
  - Confirm the LA County sidewalk vending fee ($0 the first year and $100 after, as "planned" on DEO's page) and StreetsLA's current fee (not on its page)
  - Add sidewalk vending offices for other cities with their own programs (Santa Ana, Long Beach, Anaheim and others)
- San Diego and Imperial, before launch: confirm Imperial's FBN fee ($35, from a fee page about two years old) and its cottage food and MEHKO fees; check whether unincorporated San Diego County has adopted its draft roadside vending permit

- Industry licenses, before launch:
  - Lawyer review of the married-couple notes on the salon and contractor sheets ("read the form's instructions"), and of the "answer it yourself" notes on the background questions
  - Confirm the fees in the county notes (Riverside's cottage food fees are from its 2025 form; Orange's are not listed)
  - Confirm with Orange and San Bernardino counties whether they allow home meal kitchens (MEHKO); the cards say to ask
  - The health permit sheet is general: each county's own application may ask more. Walk one county's application to check the order
- Central Valley, before launch: confirm Fresno's food and cottage food fees (from the April 2026 fee list); confirm Stanislaus County's business license phone (county pages list different numbers, so the card gives none). Kern's clerk site has no https, so the FBN card links to the county's "Starting a Business" page. Reedley's site blocks automated checks, so check its link by hand. Consider filled PDFs for these counties' FBN forms (Fresno, Kern and Stanislaus publish one)
- New state licenses, before launch: confirm the child care center application fee (from $400, from an older CDSS manual), the DMV Motor Carrier Permit fees (the card gives none), CTEC's total fees (its pages differ: $33 vs $100 + $33 + $2), and the garment fee tiers (older regulation text). Consider copy sheets for the most common ones (auto repair, trucking, child care, alcohol)

- Check the city links once a year: city sites move pages often (several block automated link checkers, so check them in a browser)
- A person walks each agency website to confirm the copy-sheet screen order, then sets `screens_verified` to `true`
- Admin PDF field-mapping screen
