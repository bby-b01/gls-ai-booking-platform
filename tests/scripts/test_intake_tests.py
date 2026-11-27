import importlib.util
import unittest
from pathlib import Path

# Load the script by filename because its hyphens prevent a normal import.
spec = importlib.util.spec_from_file_location(
    "intake_runner", Path(__file__).with_name("run-intake-tests.py")
)
runner = importlib.util.module_from_spec(spec)
spec.loader.exec_module(runner)


class ExpectedDatesTests(unittest.TestCase):
    def test_valid_ranges(self):
        for value, expected in (
            (" 2028-02-29 to 2028-03-01 ", ("2028-02-29", "2028-03-01")),
            ("2027-02-10 to 2027-02-10", ("2027-02-10", "2027-02-10")),
        ):
            with self.subTest(value=value):
                self.assertEqual(runner.expected_dates(value), expected)

    def test_invalid_ranges(self):
        for value in (
            "2027-02-29 to 2027-03-01",
            "2027-02-10 to 2027-04-31",
            "2027-02-13 to 2027-02-10",
            "02/10/2027 to 02/13/2027",
            "2027-2-10 to 2027-02-13",
            "2027-02-10 - 2027-02-13",
        ):
            with self.subTest(value=value), self.assertRaises(ValueError):
                runner.expected_dates(value)


class VerifyNewRequestTests(unittest.TestCase):
    def setUp(self):
        self.case = {
            "name": "Synthetic Guest",
            "email": "guest@example.test",
            "phone": "12345",
            "selected_lodge": "Test Lodge",
            "room_type": "Double",
            "additional_info": "Late arrival",
            "booking_dates": "2027-02-10 to 2027-02-13",
        }
        self.row = {
            "id": 42,
            "name": "Synthetic Guest",
            "email": " GUEST@example.test ",
            "phone": 12345,
            "lodge": "Test Lodge",
            "room_type": "Double",
            "additional_information": "Late arrival",
            "booking_start": "2027-02-10",
            "booking_end": "2027-02-13",
        }

    def test_matches_one_new_request(self):
        old_row = dict(self.row, id=17)
        status, request_id, _ = runner.verify_new_request(
            [{"id": "17"}], [old_row, self.row], self.case
        )
        self.assertEqual((status, request_id), ("PASS", "42"))

    def test_reports_each_field_mismatch(self):
        for field in self.row.keys() - {"id"}:
            with self.subTest(field=field):
                row = dict(self.row)
                row[field] = "wrong"
                status, request_id, detail = runner.verify_new_request([], [row], self.case)
                self.assertEqual((status, request_id), ("FAIL", "42"))
                self.assertTrue(detail.startswith(f"{field}: expected "))
                self.assertTrue(detail.endswith(", got 'wrong'"))

    def test_reports_both_missing_dates(self):
        row = dict(self.row)
        del row["booking_start"]
        del row["booking_end"]
        status, _, detail = runner.verify_new_request([], [row], self.case)
        self.assertEqual(status, "FAIL")
        self.assertIn("booking_start: expected '2027-02-10', field missing", detail)
        self.assertIn("booking_end: expected '2027-02-13', field missing", detail)

    def test_fails_when_no_new_request_has_an_id(self):
        status, request_id, detail = runner.verify_new_request(
            [{"id": "42"}], [self.row, dict(self.row, id=None)], self.case
        )
        self.assertEqual((status, request_id), ("FAIL", ""))
        self.assertIn("found 0", detail)

    def test_fails_when_two_new_requests_exist_even_if_only_one_matches(self):
        extra_row = dict(self.row, id=43, lodge="Wrong lodge")
        status, request_id, detail = runner.verify_new_request(
            [], [self.row, extra_row], self.case
        )
        self.assertEqual((status, request_id), ("FAIL", ""))
        self.assertIn("found 2", detail)
