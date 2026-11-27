import argparse
import csv
import json
import os
import re
import sys
import time
import urllib.error
import urllib.request
from datetime import date, datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CASES = ROOT / "tests" / "cases" / "gls-intake-cases.json"
RESULTS = ROOT / "tests" / "results"
COLUMNS = ["test_id", "utc_time", "status", "request_id", "elapsed_ms", "detail"]

def request_json(url, payload=None):
    data = json.dumps(payload).encode("utf-8") if payload is not None else None
    headers = {"Accept": "application/json"}
    if data is not None:
        headers["Content-Type"] = "application/json"
    req = urllib.request.Request(
        url, data=data, headers=headers,
        method="POST" if data is not None else "GET"
    )
    with urllib.request.urlopen(req, timeout=25) as resp:
        raw = resp.read().decode("utf-8")
        return resp.status, json.loads(raw)

def records_for_email(api_url, email):
    status, response = request_json(api_url)
    if status != 200 or response.get("success") is not True:
        raise ValueError("Read-only API verification failed")
    if not isinstance(response.get("data"), list):
        raise ValueError("Read-only API returned unexpected data")
    return [
        row for row in response["data"]
        if str(row.get("email") or "").strip().lower() == email.strip().lower()
    ]

def expected_dates(booking_dates):
    match = re.fullmatch(
        r"(\d{4}-\d{2}-\d{2}) to (\d{4}-\d{2}-\d{2})",
        booking_dates.strip()
    )

    if match is None:
        raise ValueError("Unsupported booking date format")

    start = date.fromisoformat(match.group(1))
    end = date.fromisoformat(match.group(2))

    if end < start:
        raise ValueError("End date is before start date")

    return start.isoformat(), end.isoformat()


def verify_new_request(before, after, case):
    before_ids = {str(row.get("id")) for row in before}
    new_rows = [
        row for row in after
        if row.get("id") is not None and str(row["id"]) not in before_ids
    ]
    if len(new_rows) != 1:
        return "FAIL", "", f"Expected exactly one new request with an ID; found {len(new_rows)}"

    row = new_rows[0]
    request_id = str(row["id"])
    expected_start, expected_end = expected_dates(case["booking_dates"])
    expected_fields = {
        "name": case["name"],
        "email": case["email"].strip().lower(),
        "phone": case["phone"],
        "lodge": case["selected_lodge"],
        "room_type": case["room_type"],
        "additional_information": case["additional_info"],
        "booking_start": expected_start,
        "booking_end": expected_end,
    }
    mismatches = []
    for field, expected in expected_fields.items():
        if field not in row:
            mismatches.append(f"{field}: expected {expected!r}, field missing")
            continue

        actual = row[field]
        comparable = actual
        if field == "email" and isinstance(actual, str):
            comparable = actual.strip().lower()
        elif field == "phone" and actual is not None:
            comparable = str(actual)
        if comparable != expected:
            mismatches.append(f"{field}: expected {expected!r}, got {actual!r}")

    if mismatches:
        return "FAIL", request_id, " | ".join(mismatches)
    return "PASS", request_id, "New request and all expected booking fields verified"


def main():
    parser = argparse.ArgumentParser(description="GLS intake integration tests")
    parser.add_argument("--case", metavar="ID", help="Run one case by ID")
    parser.add_argument("--send", action="store_true", help="Submit selected case(s)")
    parser.add_argument("--verify-api", action="store_true", help="Verify fresh saved records through local PHP API")
    parser.add_argument("--delay", type=float, default=1.5, help="Delay between cases, seconds")
    args = parser.parse_args()

    cases = json.loads(CASES.read_text(encoding="utf-8"))
    if args.case:
        cases = [case for case in cases if case.get("id", "").upper() == args.case.upper()]
        if not cases:
            parser.error(f"Unknown test case {args.case}")

    if not args.send:
        print("DRY RUN: No requests sent.")
        for case in cases:
            print(f"{case['id']}: {case['name']} ({case['email']})")
        return 0

    if not args.verify_api:
        parser.error("--send requires --verify-api to prevent unverified submissions")
    webhook = os.environ.get("GLS_TEST_WEBHOOK_URL", "").strip()
    if not webhook.startswith("https://") or not webhook.endswith("/webhook/gls-intake"):
        parser.error("Set GLS_TEST_WEBHOOK_URL to a full HTTPS GLS intake URL")
    api_url = os.environ.get("GLS_TEST_API_URL", "http://localhost:8000/api/get-requests.php")
    if not api_url.startswith("http://localhost:"):
        parser.error("GLS_TEST_API_URL must be a localhost URL")

    RESULTS.mkdir(parents=True, exist_ok=True)
    output = RESULTS / ("run-" + datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%S%fZ") + ".csv")
    rows = []
    for case in cases:
        started = time.monotonic()
        result_status, request_id, detail = "FAIL", "", ""
        try:
            before = records_for_email(api_url, case["email"])
            if before:
                result_status = "SKIPPED_EXISTING"
                detail = "Email already has saved requests; use new synthetic identity before replay"
            else:
                http_status, response = request_json(webhook, case)
                if http_status != 200 or response.get("status") != "success":
                    detail = "Webhook did not return expected success response"
                else:
                    after = records_for_email(api_url, case["email"])
                    result_status, request_id, detail = verify_new_request(before, after, case)
        except (urllib.error.URLError, TimeoutError, ValueError, KeyError, json.JSONDecodeError) as exc:
            detail = f"{type(exc).__name__}: {str(exc)[:130]}"
        row = {
            "test_id": case["id"],
            "utc_time": datetime.now(timezone.utc).isoformat(),
            "status": result_status,
            "request_id": request_id,
            "elapsed_ms": round((time.monotonic() - started) * 1000),
            "detail": detail,
        }
        rows.append(row)
        print(f"{case['id']}: {result_status} — {detail}")
        time.sleep(max(0, args.delay))

    with output.open("w", newline="", encoding="utf-8") as file:
        writer = csv.DictWriter(file, fieldnames=COLUMNS)
        writer.writeheader()
        writer.writerows(rows)
    print(f"Results: {output}")
    return 0 if all(row["status"] == "PASS" for row in rows) else 1

if __name__ == "__main__":
    raise SystemExit(main())
