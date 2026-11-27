# GLS AI Customer Inquiry & Booking Platform

This is an AI-assisted customer inquiry and booking management platform built for Great Lake Safaris, a tourism operator in Uganda.

The platform combines a customer-facing chatbot, n8n automation, OpenAI, a Railway-hosted MySQL database, and PHP employee/manager dashboards, with the goal of reducing manual reservation work, keeping customer information streamlined, and providing staff with a place to manage and review incoming requests.

> **Project status:** This is an independently developed prototype being considered for possible future implementation. It is not currently a production booking system for Great Lake Safaris.

## Project Overview

Current safari inquiries at Great Lake Safaris are mostly handled over the phone or through email, with staff having to manually copy customer details, preferences, and other information into often separate tools.

The goal of this project is to create a more integrated workflow:

1. A potential customer submits a question or booking request, which is received through the Tidio chatbot.
2. n8n receives and normalizes the incoming data.
3. OpenAI generates responses for general safari/lodge questions.
4. Booking information is stored in MySQL.
5. Employees review and manage requests through a PHP dashboard.
6. Managers monitor request volume, priority, assignment status, and other recent activity.

## System Architecture

```text
                       Visitor
                         |
                  Tidio Chatbot
                         |
                 n8n Webhooks
                   /       \
                  /         \
           GLS Intake    GLS AI Answer
                |             |
        Railway MySQL     OpenAI API
                |             |
       PHP Employee /     Tidio Reply
       Manager Dashboards
```

The two n8n workflows have separate responsibilities: **GLS Intake** processes customer booking information, while **GLS AI Answer** handles general customer questions. This separation makes it easier to test and troubleshoot the two paths independently.

## Platform Components

### Manager Dashboard

This provides a high-level view of the platform activity. Managers can view incoming requests, booking status and priorities, employee workload, and requests requiring attention.

### Employee Dashboard

Employees are able to expand requests directly from the dashboard and review customer information, booking details, internal notes, and conversation history, all from the same main workspace.

### Booking Intake Automation

The **GLS Intake** workflow receives customer booking data, normalizes the request, creates/updates the customer, stores the collected data, parses the booking dates, and creates the reservation request.

### AI Customer Response Automation

The **GLS AI Answer** workflow receives and normalizes the customer question, constructs the prompt and sends the customer's question to OpenAI, receives and prepares the response for Tidio, and sends it back to the chat through the webhook.

### Screenshots

The screenshots below show the employee and manager dashboards, along with the two n8n workflows.

![Employee request workspace](docs/screenshots/employee-request-workspace.png)
![Manager dashboard](docs/screenshots/manager-dashboard-overview.png)
![Booking intake workflow](docs/screenshots/n8n-gls-intake.png)
![AI response workflow](docs/screenshots/n8n-gls-ai-answer.png)

## Technology Stack

| Area | Technologies |
| --- | --- |
| Backend and dashboards | PHP, HTML, CSS, JavaScript |
| Database | MySQL, Railway |
| Automation | n8n, webhooks |
| AI responses | OpenAI API |
| Customer chat | Tidio |
| Integration testing | Python (`unittest`, `urllib`, `argparse`, JSON, CSV) |
| Local development | PHP development server, ngrok |
| Version control | Git, GitHub |

## Data Model

The platform stores related information in separate tables:

- `contacts` — customer information.
- `conversations` — conversation threads associated with contacts.
- `messages` — incoming and outgoing messages.
- `requests` — booking and inquiry details, including dates, status, priority, and assigned employee.
- `employees` — staff records used for request assignment.

The application also uses internal request notes in its working database. The database schema included in the development repository is an earlier snapshot and needs to be reconciled with subsequent changes before it can be described as a complete database setup script.

## Testing & Validation

The system was tested incrementally: webhook payloads were inspected in n8n, database values were checked through the PHP API, and booking information was compared with the employee dashboard.

### Python Integration Test Runner

A Python command-line test runner submits synthetic booking fixtures to the GLS Intake webhook and verifies newly saved requests through the local PHP API. The runner:

- Checks for a **new request ID** rather than assuming a successful webhook response means data was saved correctly.
- Compares **eight fields**: name, email, phone, lodge, room type, additional information, booking start, and booking end.
- Flags missing fields and unexpected multiple new requests.
- Validates fixture date formats and chronological order.
- Exports timestamped CSV results.
- Avoids resubmitting a test identity already present in the database. This is a runner safeguard, **not** backend duplicate prevention.

### Verified Results

| Check | Observed result |
| --- | --- |
| Offline Python unit tests | **7/7 passed** |
| Automated booking verification (GLS-A02 through A05) | **4/4 passed**, with eight matching booking fields per request |
| Boundary-date scenarios | Same-day, leap-day, and cross-year dates were persisted as expected |
| Manual Tidio booking submission | Request appeared in the employee dashboard |
| Customer-facing AI conversations | Questions and follow-ups were answered; unsupported exact prices and availability were not invented |
| Employee and manager workflows | Search/filter, assignment, notes, priority/status updates, and dashboard reporting were manually checked |

These results demonstrate the tested prototype paths, **not** comprehensive production coverage. Direct webhook tests bypass the Tidio interface, and the Python runner does not verify all related conversation and message records.

### Running Offline Unit Tests

From the root of the portfolio repository:

```bash
python3 -m unittest discover -s tests/scripts -v
```

To preview the synthetic booking cases without sending requests:

```bash
python3 tests/scripts/run-intake-tests.py
```

Live integration runs require a separately configured **isolated test database**, PHP API, n8n workflow, and webhook. Do not run sample bookings against a customer database.

## Development Challenges and Lessons Learned

There were four major challenges encountered throughout the development of this project. These included:

### 1. Workflow Architecture

One of the earliest challenges was trying to handle both customer inquiries and bookings within the same workflow. This caused difficulty in troubleshooting failures and managing both processes. After re-evaluation, the workflow was split into the two distinct workflows behind the platform today: **GLS Intake** for booking inquiries and **GLS AI Answer**, which handles general questions through OpenAI. This helped me understand the importance of separating responsibilities when designing software systems and the importance of proper workflow architecture.

### 2. Connecting External Sources to Local Development

Workflows were built and tested on a local n8n instance, preventing direct communication between Tidio and n8n. This was bypassed by using ngrok to create a public HTTPS endpoint to forward incoming messages to the local n8n instance. This also meant having to configure the correct webhook URL whenever restarting the development environment. This experience helped me better understand webhooks and tunneling, as well as how local developments can and cannot communicate with external services.

### 3. Correctly Transferring Data Between n8n, MySQL, and PHP

One of the biggest challenges was ensuring customer data remained consistent as it moved through the different connected services. At numerous times during development, data did not appear where expected, which led to re-evaluation of how data moved through nodes and making adjustments to mappings and queries within both n8n and MySQL. This improved my understanding of how backend systems share information and why verifying data at each stage is essential.

### 4. Difference Between Functional and Production-Ready Software

Another one of the biggest challenges came during the testing phase. Although the booking workflow was able to successfully process valid booking requests, certain parts, for example the date-parsing logic, couldn't properly validate certain inputs. Subsequent comparison of the Python testing framework and the n8n JavaScript code helped me better understand the difference between data extraction and validation. It also reinforced the importance of testing edge cases and how working prototypes still need further error handling, security, and validation.

## Local Development

This is a **development-only** setup outline, not a production deployment guide.

**Requirements:** PHP with PDO MySQL support, an isolated MySQL database, n8n, and configured OpenAI credentials. Tidio and ngrok are needed only when testing the complete chatbot-to-local-webhook path.

1. Copy the example environment configuration and fill in values for your own test database:

   ```bash
   cp .env.example .env
   ```

2. Load database variables and start the PHP development server from the repository root:

   ```bash
   set -a
   source .env
   set +a
   cd portal
   php -S localhost:8000
   ```

3. Open `http://localhost:8000/dashboard.php` **only in a controlled local test environment**.

4. Import the n8n workflow exports, configure your own MySQL and OpenAI credentials, and confirm node parameters before enabling any webhook. For local Tidio integration tests, configure an appropriate HTTPS tunnel and start n8n with the matching `WEBHOOK_URL`.

The included database schema may require updates to match features added during later development. Do not assume it is a complete one-command installation.

## Known Limitations and Future Work

This is **not a production-ready reservation system**. Outstanding work includes:

- Authentication, authorization, and role-based access for dashboard and API endpoints.
- Protection for webhook endpoints and safer database query parameterization.
- Stronger required-field and calendar-date validation, with clear rejection paths.
- Handling ambiguous natural-language booking dates without silently losing input.
- Backend protection against duplicate requests on retries.
- Reconciliation of the documented database schema with the current working database.
- More extensive error-path, security, and end-to-end integration testing.
- Deployment and monitoring appropriate for real customer information.

Potential future features include quotation and reservation management, staff notification workflows, analytics, and AI-assisted summaries.

## Project Scope

This repository is intended to demonstrate my work in backend development, relational data modeling, API and webhook integration, workflow automation, applied AI, and automated testing. It is a portfolio prototype, **not an official Great Lake Safaris production application**.
