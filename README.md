<h1><img src="public/favicon.svg" width="30" alt=""> ActivityFlow</h1>

Lets students vote for school activities, assigns them fairly, and keeps track of payments and consent forms.

**The server never learns any names.** Students log in with a random code. The list that links codes to names is
created in the organizer's browser and stays there, along with the file it is exported to.

![Dashboard](docs/screenshots/dashboard.png)

## How it works

1. **Import.** The organizer opens a spreadsheet of names and classes. The browser generates the codes and sends only those to the server.
2. **Phase 1.** Every student gets a printed letter with a login QR code and ranks their favourite activities.
3. **Distribution.** One click assigns everyone, respecting priorities and activity limits.
4. **Phase 2.** A second letter shows the assigned activity, the price and a consent form to sign and return.
5. **Tracking.** Bank statements and returned forms are matched by code.

### Voting

Scanning the QR code logs in directly. Students browse the activities, pick their priorities, answer extra questions that
can change the price, and accept the terms. The payment details appear once they are due.

<p align="center">
  <img src="docs/screenshots/voter-activities.png" width="155" alt="Activities">
  <img src="docs/screenshots/voter-priorities.png" width="155" alt="Priorities">
  <img src="docs/screenshots/voter-questions.png" width="155" alt="Questions">
  <img src="docs/screenshots/voter-terms.png" width="155" alt="Terms">
  <img src="docs/screenshots/voter-payment.png" width="155" alt="Payment">
</p>

### Letters

Letters are [Typst](https://typst.app) templates that are filled in and rendered to PDF in the browser, one file per class.
They can contain a login QR code, a SEPA payment QR code and a barcode of the student's code.

<p align="center">
  <img src="docs/screenshots/letter-phase-1.png" width="390" alt="Phase 1 letter">
  <img src="docs/screenshots/letter-phase-2.png" width="390" alt="Phase 2 letter">
</p>

The phase 1 letter is shown with one price for everyone, the phase 2 letter with a price per activity and a consent form.

Start from [phase_1.typ](examples/phase_1.typ) and [phase_2.typ](examples/phase_2.typ) and paste them into Settings > Content.

### Distribution

Either balanced matching, which optimizes the priorities of all voters together, or randomized first come, first served.
Anyone left over, including students who did not vote, goes to a fallback activity with free places.

![Distribution](docs/screenshots/distribution.png)

### Payments and consent forms

**Bank import** finds codes, amounts and dates in a semicolon separated CSV export, including payments for several
students at once. Wrong amounts and duplicates are listed.

**Consent scanner** checks off returned forms by their barcode with any USB scanner and shows the activity to sort them into.

<p align="center">
  <img src="docs/screenshots/bank-import.png" width="390" alt="Bank import">
  <img src="docs/screenshots/consent-scanner.png" width="390" alt="Consent scanner">
</p>

### Also included

- Excel exports per class and per activity
- German and English, with every text editable
- Configurable number of priorities, code format, currency suffix and privacy policy
- Hourly database backups, optionally encrypted and copied to S3

## Running it

```sh
docker compose up -d --build
docker compose logs app | grep "Generated login"
```

Voting is at <http://localhost:8080>, the admin panel at <http://localhost:8080/admin>. All data lives in the `data` volume.
Building takes about 2 GB of memory. The running containers are limited to 768 MB and use 100 to 160 MB.

Optional settings go into a `.env` file next to `compose.yaml`:

| Variable | Purpose |
|---|---|
| `APP_URL` | Public address, used in the login QR codes. Default `http://localhost:8080` |
| `PORT` | Port on the host. Default `8080` |
| `ADMIN_PASSWORD` | Password for the `admin` user, applied on every start |
| `TRUSTED_PROXIES` | Address of your reverse proxy, needed for HTTPS |
| `BACKUP_ARCHIVE_PASSWORD` | Encrypts the backups |

S3 options are listed in [compose.yaml](compose.yaml). Change a password with
`docker compose exec app php artisan admin:password`.

### Demo data

On an empty installation, this creates the fictional event from the screenshots, midway through phase 1:

```sh
docker compose exec app php artisan db:seed --class=DemoSeeder --force
```

Log in as a voter with `EJS343`. For the admin side, load [demo_mappings.csv](examples/demo_mappings.csv) under
Upload > Load mappings.

## Status

Built for a school event and not actively developed. Known gaps:

- Only select questions are shown to voters. The other field types exist in the admin panel but do nothing yet.
- Logins are limited to 10 per minute across all voters, so a whole class cannot log in at the same moment.
- Codes are pseudonyms: whoever has the mapping file can see how each student voted. Keep it safe.

## License

[MIT](LICENSE). The bundled Inter font is licensed under the [SIL Open Font License](https://openfontlicense.org).

Built with Laravel, Filament, Livewire and Typst.
