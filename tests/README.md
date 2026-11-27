# GLS test runner (starter)

Runs synthetic booking scenarios directly against the GLS Intake webhook. Uses Python standard library only. Begin with dry-run; live submissions create records in the Railway database.

## Requirements
- Local n8n, ngrok, and PHP portal running.
- GLS Intake active; local PHP portal connected to intended **test** database.
- Confirm that Tidio demo works independently (direct webhook tests do not exercise Tidio).
- Use `WEBHOOK_URL` when starting local n8n; do not commit keys or local `.env`.

## Start with no network traffic
```bash
cd ~/gls-ai-platform
python3 tests/scripts/run-intake-tests.py
```

## When ready to send
```bash
export GLS_TEST_WEBHOOK_URL="https://YOUR-CURRENT-NGROK-DOMAIN/webhook/gls-intake"
python3 tests/scripts/run-intake-tests.py --case GLS-A01 --send --verify-api
```

The verification API defaults to `http://localhost:8000/api/get-requests.php`. Test the endpoint locally before running a batch. Result CSVs are written under `tests/results/` and should be reviewed before sharing. The initial fixtures cover three valid cases; the planned 40 automated cases are not yet implemented.

## Run offline unit tests

From the repository root, run:

```bash
python3 -m unittest discover -s tests/scripts -v
```

The tests use Python's standard library and in-memory records. They do not contact n8n, the PHP API, or Railway.

## Runner behavior

- `--send` requires `--verify-api`.
- The script reads existing requests before sending and skips a test email that already has records. The earlier GLS-03 fixture should **not** be rerun without a fresh identity.
- `PASS` requires exactly one new request ID and matching name, email, phone, lodge, room type, additional information, booking start, and booking end.
- Supply fixture dates as `YYYY-MM-DD to YYYY-MM-DD`. Both must be valid calendar dates and the end must be on or after the start.
- On a field mismatch, the console and CSV `detail` list each affected API field, the expected value, and the actual value or a missing-field message.
- `PASS` covers the booking request itself. Linked conversation and message records are outside the runner's checks.
- `SKIPPED_EXISTING` means no new request was submitted for that case.
- GLS-A01 and GLS-A02 are automation-specific IDs, distinct from GLS-04 and GLS-05 (manual AI tests).
- Reports stay in ignored `tests/results/`. Only share sanitized summaries.
- Never send test traffic to a real customer database until isolation, access control and safe cleanup are in place.
