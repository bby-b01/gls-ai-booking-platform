<?php

declare(strict_types=1);

require_once __DIR__ . "/../config/database.php";

$dashboardError = null;

$metrics = [
    "total" => 0,
    "new" => 0,
    "open" => 0,
    "pending" => 0,
    "closed" => 0,
    "high_priority" => 0,
    "unassigned" => 0
];

$recentRequests = [];
$attentionRequests = [];

try {
    /*
     * Load all summary metrics in one database query.
     *
     * MySQL evaluates conditions such as status = 'new' as either
     * 1 or 0. SUM() therefore counts matching rows.
     */
    $metricsStatement = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            COALESCE(SUM(status = 'new'), 0) AS new_count,
            COALESCE(SUM(status = 'open'), 0) AS open_count,
            COALESCE(SUM(status = 'pending'), 0) AS pending_count,
            COALESCE(SUM(status = 'closed'), 0) AS closed_count,
            COALESCE(SUM(priority = 'high'), 0) AS high_priority_count,
            COALESCE(SUM(assigned_to IS NULL), 0) AS unassigned_count
         FROM requests"
    );

    $metricsRow = $metricsStatement->fetch();

    if (is_array($metricsRow)) {
        $metrics = [
            "total" => (int) ($metricsRow["total"] ?? 0),
            "new" => (int) ($metricsRow["new_count"] ?? 0),
            "open" => (int) ($metricsRow["open_count"] ?? 0),
            "pending" => (int) ($metricsRow["pending_count"] ?? 0),
            "closed" => (int) ($metricsRow["closed_count"] ?? 0),
            "high_priority" =>
                (int) ($metricsRow["high_priority_count"] ?? 0),
            "unassigned" =>
                (int) ($metricsRow["unassigned_count"] ?? 0)
        ];
    }

    /*
     * Load the ten newest requests for manager review.
     *
     * LEFT JOIN keeps a request visible even if its contact record
     * is missing or incomplete.
     */
    $recentStatement = $pdo->query(
        "SELECT
            requests.id,
            requests.lodge,
            requests.room_type,
            requests.status,
            requests.priority,
            requests.assigned_to,
            requests.created_at,
            contacts.name,
            contacts.email,
        employees.name AS assigned_employee_name
         FROM requests
         LEFT JOIN contacts
            ON contacts.id = requests.contact_id
     LEFT JOIN employees
            ON employees.id = requests.assigned_to
         ORDER BY requests.created_at DESC, requests.id DESC
         LIMIT 10"
    );

    $recentRequests = $recentStatement->fetchAll();
/*
 * Load requests requiring management attention.
 *
 * A request is included when it is:
 * - high priority;
 * - newly received; or
 * - not assigned to an employee.
 *
 * High-priority records appear first, followed by new requests,
 * unassigned requests, and then the oldest requests.
 */
$attentionStatement = $pdo->query(
    "SELECT
        requests.id,
        requests.lodge,
        requests.room_type,
        requests.status,
        requests.priority,
        requests.assigned_to,
        requests.created_at,
        contacts.name,
        contacts.email
     FROM requests
     LEFT JOIN contacts
        ON contacts.id = requests.contact_id
     WHERE
        requests.priority = 'high'
        OR requests.status = 'new'
        OR requests.assigned_to IS NULL
     ORDER BY
        (requests.priority = 'high') DESC,
        (requests.status = 'new') DESC,
        (requests.assigned_to IS NULL) DESC,
        requests.created_at ASC,
        requests.id ASC
     LIMIT 8"
);

$attentionRequests = $attentionStatement->fetchAll();

} catch (PDOException $e) {
    $dashboardError =
        "The manager dashboard could not load its database information.";
}

/*
 * Safely format text for browser output.
 */
function escapeValue(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

/*
 * Convert a stored date into a more readable manager-facing value.
 */
function formatDashboardDate(mixed $value): string
{
    $rawDate = trim((string) $value);

    if ($rawDate === "") {
        return "Unknown";
    }

    $timestamp = strtotime($rawDate);

    if ($timestamp === false) {
        return $rawDate;
    }

    return date("M j, Y g:i A", $timestamp);
}
/*
 * Convert a request date into a short age description.
 */
function formatRequestAge(mixed $value): string
{
    $rawDate = trim((string) $value);

    if ($rawDate === "") {
        return "Unknown age";
    }

    $timestamp = strtotime($rawDate);

    if ($timestamp === false) {
        return "Unknown age";
    }

    $seconds = max(0, time() - $timestamp);

    if ($seconds < 3600) {
        $minutes = max(1, (int) floor($seconds / 60));

        return $minutes === 1
            ? "1 minute"
            : $minutes . " minutes";
    }

    if ($seconds < 86400) {
        $hours = (int) floor($seconds / 3600);

        return $hours === 1
            ? "1 hour"
            : $hours . " hours";
    }

    $days = (int) floor($seconds / 86400);

    return $days === 1
        ? "1 day"
        : $days . " days";
}

/*
 * Limit status values used as CSS class names.
 */
function statusClass(mixed $status): string
{
    $allowed = [
        "new",
        "open",
        "pending",
        "closed"
    ];

    $normalized = strtolower(trim((string) $status));

    return in_array($normalized, $allowed, true)
        ? $normalized
        : "unknown";
}

/*
 * Limit priority values used as CSS class names.
 */
function priorityClass(mixed $priority): string
{
    $allowed = [
        "low",
        "medium",
        "high"
    ];

    $normalized = strtolower(trim((string) $priority));

    return in_array($normalized, $allowed, true)
        ? $normalized
        : "unknown";
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>GLS Manager Dashboard</title>

    <style>
        :root {
            --forest-green: #365437;
            --deep-green: #263f29;
            --burnt-orange: #c6541c;
            --warm-cream: #f7f3ea;
            --light-cream: #fffdf8;
            --sand: #d8ccae;
            --soft-sand: #ebe3d2;
            --charcoal: #2f332f;
            --muted-text: #6d716b;
            --white: #ffffff;
            --danger: #a64235;
            --shadow: 0 10px 30px rgba(38, 63, 41, 0.08);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: var(--warm-cream);
            color: var(--charcoal);
            font-family:
                -apple-system,
                BlinkMacSystemFont,
                "Segoe UI",
                sans-serif;
        }

        a {
            color: inherit;
        }

        .application-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            padding: 22px 40px;
            background: var(--deep-green);
            color: var(--white);
        }

        .brand-block {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .brand-mark {
            display: grid;
            width: 48px;
            height: 48px;
            place-items: center;
            border: 2px solid var(--sand);
            border-radius: 50%;
            color: var(--sand);
            font-size: 19px;
            font-weight: 800;
        }

        .brand-copy strong,
        .brand-copy span {
            display: block;
        }

        .brand-copy strong {
            font-size: 18px;
            letter-spacing: 0.04em;
        }

        .brand-copy span {
            margin-top: 3px;
            color: var(--sand);
            font-size: 13px;
        }

        .employee-link {
            padding: 10px 16px;
            border: 1px solid rgba(255, 255, 255, 0.4);
            border-radius: 999px;
            color: var(--white);
            text-decoration: none;
            font-size: 14px;
            font-weight: 700;
        }

        .employee-link:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .dashboard-shell {
            width: min(1400px, calc(100% - 40px));
            margin: 0 auto;
            padding: 40px 0 64px;
        }

        .page-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 24px;
            margin-bottom: 28px;
        }

        .page-heading h1 {
            margin: 0;
            color: var(--deep-green);
            font-size: clamp(28px, 4vw, 42px);
            line-height: 1.1;
        }

        .page-heading p {
            max-width: 720px;
            margin: 10px 0 0;
            color: var(--muted-text);
            line-height: 1.6;
        }

        .date-context {
            color: var(--forest-green);
            font-size: 14px;
            font-weight: 700;
            white-space: nowrap;
        }

        .error-message {
            margin-bottom: 24px;
            padding: 16px 18px;
            border-left: 5px solid var(--danger);
            border-radius: 10px;
            background: #fff0ec;
            color: var(--danger);
            font-weight: 700;
        }

        .metric-grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(180px, 1fr));
            gap: 18px;
            margin-bottom: 30px;
        }

        .metric-card {
            position: relative;
            overflow: hidden;
            min-height: 145px;
            padding: 22px;
            border: 1px solid var(--soft-sand);
            border-radius: 18px;
            background: var(--light-cream);
            box-shadow: var(--shadow);
        }

        .metric-card::after {
            position: absolute;
            right: -24px;
            bottom: -32px;
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: rgba(198, 84, 28, 0.08);
            content: "";
        }

        .metric-label {
            display: block;
            color: var(--muted-text);
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .metric-value {
            display: block;
            margin-top: 16px;
            color: var(--deep-green);
            font-size: 40px;
            font-weight: 800;
            line-height: 1;
        }

        .metric-description {
            display: block;
            margin-top: 13px;
            color: var(--muted-text);
            font-size: 13px;
        }

        .metric-card.attention {
            border-top: 5px solid var(--burnt-orange);
        }

        .metric-card.success {
            border-top: 5px solid var(--forest-green);
        }

        .content-card {
            overflow: hidden;
            border: 1px solid var(--soft-sand);
            border-radius: 20px;
            background: var(--light-cream);
            box-shadow: var(--shadow);
        }

        .content-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 22px 24px;
            border-bottom: 1px solid var(--soft-sand);
        }

        .content-card-header h2 {
            margin: 0;
            color: var(--deep-green);
            font-size: 20px;
        }

        .content-card-header p {
            margin: 5px 0 0;
            color: var(--muted-text);
            font-size: 14px;
        }

        .open-workspace-link {
            padding: 10px 15px;
            border-radius: 999px;
            background: var(--burnt-orange);
            color: var(--white);
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 16px 18px;
            border-bottom: 1px solid var(--soft-sand);
            text-align: left;
            vertical-align: middle;
        }

        th {
            background: #f2ecdf;
            color: var(--deep-green);
            font-size: 12px;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        td {
            font-size: 14px;
        }

        tbody tr:hover {
            background: #fcf8ef;
        }

        tbody tr:last-child td {
            border-bottom: 0;
        }

        .request-id {
            color: var(--burnt-orange);
            font-weight: 800;
        }

        .customer-name {
            display: block;
            color: var(--deep-green);
            font-weight: 750;
        }

        .customer-email {
            display: block;
            margin-top: 4px;
            color: var(--muted-text);
            font-size: 12px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            min-height: 27px;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            text-transform: capitalize;
        }

        .status-new {
            background: #e5eef8;
            color: #315d89;
        }

        .status-open {
            background: #e6f1e8;
            color: var(--forest-green);
        }

        .status-pending {
            background: #fff0d6;
            color: #8f6115;
        }

        .status-closed {
            background: #ececea;
            color: #555954;
        }

        .status-unknown {
            background: #f1eded;
            color: #6d6262;
        }

        .priority-low {
            background: #edf4ed;
            color: var(--forest-green);
        }

        .priority-medium {
            background: #f4eddc;
            color: #7e641d;
        }

        .priority-high {
            background: #f8dfd8;
            color: var(--danger);
        }

        .priority-unknown {
            background: #f1eded;
            color: #6d6262;
        }

        .assignment-empty {
            color: var(--burnt-orange);
            font-weight: 750;
        }

        .empty-state {
            padding: 46px 24px;
            color: var(--muted-text);
            text-align: center;
        }

    .pipeline-card {
    margin-bottom: 30px;
    padding: 24px;
    border: 1px solid var(--soft-sand);
    border-radius: 20px;
    background: var(--light-cream);
    box-shadow: var(--shadow);
}

.pipeline-header {
    margin-bottom: 22px;
}

.pipeline-header h2 {
    margin: 0;
    color: var(--deep-green);
    font-size: 20px;
}

.pipeline-header p {
    margin: 6px 0 0;
    color: var(--muted-text);
    font-size: 14px;
}

.pipeline-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}

.pipeline-stage {
    position: relative;
    padding: 18px;
    border: 1px solid var(--soft-sand);
    border-radius: 15px;
    background: var(--white);
}

.pipeline-stage:not(:last-child)::after {
    position: absolute;
    top: 50%;
    right: -12px;
    z-index: 2;
    color: var(--burnt-orange);
    content: "→";
    font-size: 18px;
    font-weight: 800;
    transform: translateY(-50%);
}

.pipeline-stage-label {
    display: block;
    color: var(--muted-text);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.pipeline-stage-value {
    display: block;
    margin-top: 10px;
    color: var(--deep-green);
    font-size: 30px;
    font-weight: 800;
}

.pipeline-bar {
    height: 7px;
    margin-top: 15px;
    overflow: hidden;
    border-radius: 999px;
    background: var(--soft-sand);
}

.pipeline-bar-fill {
    height: 100%;
    border-radius: inherit;
    background: var(--burnt-orange);
}

.attention-card {
    margin-bottom: 30px;
    overflow: hidden;
    border: 1px solid var(--soft-sand);
    border-radius: 20px;
    background: var(--light-cream);
    box-shadow: var(--shadow);
}

.attention-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 22px 24px;
    border-bottom: 1px solid var(--soft-sand);
}

.attention-card-header h2 {
    margin: 0;
    color: var(--deep-green);
    font-size: 20px;
}

.attention-card-header p {
    margin: 6px 0 0;
    color: var(--muted-text);
    font-size: 14px;
}

.attention-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 38px;
    min-height: 38px;
    padding: 6px 11px;
    border-radius: 999px;
    background: var(--burnt-orange);
    color: var(--white);
    font-size: 14px;
    font-weight: 800;
}

.attention-list {
    display: grid;
    gap: 0;
}

.attention-item {
    display: grid;
    grid-template-columns:
        minmax(80px, 0.6fr)
        minmax(180px, 1.5fr)
        minmax(150px, 1.2fr)
        minmax(170px, 1.3fr)
        minmax(90px, 0.7fr);
    align-items: center;
    gap: 18px;
    padding: 18px 24px;
    border-bottom: 1px solid var(--soft-sand);
}

.attention-item:last-child {
    border-bottom: 0;
}

.attention-item:hover {
    background: #fcf8ef;
}

.attention-request {
    color: var(--burnt-orange);
    font-weight: 800;
}

.attention-customer strong,
.attention-destination strong {
    display: block;
    color: var(--deep-green);
}

.attention-customer span,
.attention-destination span {
    display: block;
    margin-top: 4px;
    color: var(--muted-text);
    font-size: 12px;
}

.attention-reasons {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.attention-reason {
    display: inline-flex;
    padding: 5px 9px;
    border-radius: 999px;
    background: #f8dfd8;
    color: var(--danger);
    font-size: 11px;
    font-weight: 800;
}

.attention-age {
    color: var(--muted-text);
    font-size: 13px;
    font-weight: 700;
    text-align: right;
}

        @media (max-width: 760px) {
            .application-header {
                align-items: flex-start;
                padding: 20px;
            }

            .employee-link {
                display: none;
            }

            .dashboard-shell {
                width: min(100% - 24px, 1400px);
                padding-top: 28px;
            }

        .pipeline-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
        }

            .pipeline-stage:not(:last-child)::after {
            display: none;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .metric-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .content-card-header {
                align-items: flex-start;
                flex-direction: column;
        .attention-card-header {
    align-items: flex-start;
}

.attention-item {
    grid-template-columns: 1fr 1fr;
}

.attention-reasons {
    grid-column: 1 / -1;
}

.attention-age {
    text-align: left;
}
            }
        }

        @media (max-width: 480px) {
            .metric-grid {
                grid-template-columns: 1fr;
            }
        .pipeline-grid {
            grid-template-columns: 1fr;

        .attention-item {
    grid-template-columns: 1fr;
}

.attention-reasons {
    grid-column: auto;
}
            }
        }
    </style>
</head>

<body>
    <header class="application-header">
        <div class="brand-block">
            <div class="brand-mark" aria-hidden="true">
                GLS
            </div>

            <div class="brand-copy">
                <strong>Great Lakes Safaris</strong>
                <span>Reservation Operations Platform</span>
            </div>
        </div>

        <a
            class="employee-link"
            href="../dashboard.php"
        >
            Open Employee Workspace
        </a>
    </header>

    <main class="dashboard-shell">
        <section class="page-heading">
            <div>
                <h1>Manager Dashboard</h1>

                <p>
                    A real-time overview of customer inquiries,
                    request progress, and work requiring attention.
                </p>
            </div>

            <div class="date-context">
                <?= escapeValue(date("l, F j, Y")) ?>
            </div>
        </section>

        <?php if ($dashboardError !== null): ?>
            <div class="error-message" role="alert">
                <?= escapeValue($dashboardError) ?>
            </div>
        <?php endif; ?>

        <section
            class="metric-grid"
            aria-label="Reservation summary"
        >
            <article class="metric-card">
                <span class="metric-label">
                    Total Requests
                </span>

                <strong class="metric-value">
                    <?= escapeValue($metrics["total"]) ?>
                </strong>

                <span class="metric-description">
                    All inquiries in the platform
                </span>
            </article>

            <article class="metric-card attention">
                <span class="metric-label">
                    New
                </span>

                <strong class="metric-value">
                    <?= escapeValue($metrics["new"]) ?>
                </strong>

                <span class="metric-description">
                    Recently received inquiries
                </span>
            </article>

            <article class="metric-card">
                <span class="metric-label">
                    Open
                </span>

                <strong class="metric-value">
                    <?= escapeValue($metrics["open"]) ?>
                </strong>

                <span class="metric-description">
                    Requests currently in progress
                </span>
            </article>

            <article class="metric-card">
                <span class="metric-label">
                    Pending
                </span>

                <strong class="metric-value">
                    <?= escapeValue($metrics["pending"]) ?>
                </strong>

                <span class="metric-description">
                    Requests awaiting further action
                </span>
            </article>

            <article class="metric-card success">
                <span class="metric-label">
                    Closed
                </span>

                <strong class="metric-value">
                    <?= escapeValue($metrics["closed"]) ?>
                </strong>

                <span class="metric-description">
                    Completed or closed requests
                </span>
            </article>

            <article class="metric-card attention">
                <span class="metric-label">
                    High Priority
                </span>

                <strong class="metric-value">
                    <?= escapeValue($metrics["high_priority"]) ?>
                </strong>

                <span class="metric-description">
                    Requests needing prompt attention
                </span>
            </article>

            <article class="metric-card attention">
                <span class="metric-label">
                    Unassigned
                </span>

                <strong class="metric-value">
                    <?= escapeValue($metrics["unassigned"]) ?>
                </strong>

                <span class="metric-description">
                    Requests without an employee
                </span>
            </article>
        </section>

    <section class="pipeline-card">
    <header class="pipeline-header">
        <h2>Booking Pipeline</h2>

        <p>
            Current request distribution across the supported
            reservation stages.
        </p>
    </header>

    <?php
    $pipelineStages = [
        [
            "label" => "New",
            "value" => $metrics["new"]
        ],
        [
            "label" => "Open",
            "value" => $metrics["open"]
        ],
        [
            "label" => "Pending",
            "value" => $metrics["pending"]
        ],
        [
            "label" => "Closed",
            "value" => $metrics["closed"]
        ]
    ];

    $pipelineMaximum = max(
        1,
        $metrics["new"],
        $metrics["open"],
        $metrics["pending"],
        $metrics["closed"]
    );
    ?>

    <div class="pipeline-grid">
        <?php foreach ($pipelineStages as $stage): ?>
            <?php
            $pipelineWidth = (
                ((int) $stage["value"]) / $pipelineMaximum
            ) * 100;
            ?>

            <article class="pipeline-stage">
                <span class="pipeline-stage-label">
                    <?= escapeValue($stage["label"]) ?>
                </span>

                <strong class="pipeline-stage-value">
                    <?= escapeValue($stage["value"]) ?>
                </strong>

                <div
                    class="pipeline-bar"
                    aria-hidden="true"
                >
                    <div
                        class="pipeline-bar-fill"
                        style="width:
                            <?= escapeValue(
                                number_format(
                                    $pipelineWidth,
                                    2,
                                    ".",
                                    ""
                                )
                            ) ?>%;"
                    ></div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="attention-card">
    <header class="attention-card-header">
        <div>
            <h2>Requests Requiring Attention</h2>

            <p>
                High-priority, new, or currently unassigned inquiries.
            </p>
        </div>

        <span
            class="attention-count"
            aria-label="<?= escapeValue(
                count($attentionRequests)
            ) ?> requests shown"
        >
            <?= escapeValue(count($attentionRequests)) ?>
        </span>
    </header>

    <?php if (empty($attentionRequests)): ?>
        <div class="empty-state">
            No requests currently require management attention.
        </div>

    <?php else: ?>
        <div class="attention-list">
            <?php foreach ($attentionRequests as $request): ?>
                <?php
                $attentionReasons = [];

                if (
                    strtolower(
                        trim((string) ($request["priority"] ?? ""))
                    ) === "high"
                ) {
                    $attentionReasons[] = "High priority";
                }

                if (
                    strtolower(
                        trim((string) ($request["status"] ?? ""))
                    ) === "new"
                ) {
                    $attentionReasons[] = "New inquiry";
                }

                if (empty($request["assigned_to"])) {
                    $attentionReasons[] = "Unassigned";
                }

                $attentionCustomerName = trim(
                    (string) ($request["name"] ?? "")
                );

                $attentionCustomerEmail = trim(
                    (string) ($request["email"] ?? "")
                );

                $attentionLodge = trim(
                    (string) ($request["lodge"] ?? "")
                );

                $attentionRoomType = trim(
                    (string) ($request["room_type"] ?? "")
                );
                ?>

                <article class="attention-item">
                    <div class="attention-request">
                        Request
                        #<?= escapeValue($request["id"] ?? "") ?>
                    </div>

                    <div class="attention-customer">
                        <strong>
                            <?= escapeValue(
                                $attentionCustomerName !== ""
                                    ? $attentionCustomerName
                                    : "Unknown customer"
                            ) ?>
                        </strong>

                        <?php if ($attentionCustomerEmail !== ""): ?>
                            <span>
                                <?= escapeValue(
                                    $attentionCustomerEmail
                                ) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="attention-destination">
                        <strong>
                            <?= escapeValue(
                                $attentionLodge !== ""
                                    ? $attentionLodge
                                    : "Lodge not provided"
                            ) ?>
                        </strong>

                        <span>
                            <?= escapeValue(
                                $attentionRoomType !== ""
                                    ? $attentionRoomType
                                    : "Room type not provided"
                            ) ?>
                        </span>
                    </div>

                    <div class="attention-reasons">
                        <?php foreach (
                            $attentionReasons as $reason
                        ): ?>
                            <span class="attention-reason">
                                <?= escapeValue($reason) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>

                    <div class="attention-age">
                        <?= escapeValue(
                            formatRequestAge(
                                $request["created_at"] ?? ""
                            )
                        ) ?>
                        old
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

        <section class="content-card">
            <header class="content-card-header">
                <div>
                    <h2>Recent Requests</h2>

                    <p>
                        The ten newest customer inquiries.
                    </p>
                </div>

                <a
                    class="open-workspace-link"
                    href="../dashboard.php"
                >
                    View All Requests
                </a>
            </header>

            <?php if (empty($recentRequests)): ?>
                <div class="empty-state">
                    No reservation requests are available yet.
                </div>

            <?php else: ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Request</th>
                                <th>Customer</th>
                                <th>Lodge</th>
                                <th>Room Type</th>
                                <th>Status</th>
                                <th>Priority</th>
                                <th>Assigned</th>
                                <th>Received</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach (
                                $recentRequests as $request
                            ): ?>
                                <?php
                                $requestStatus =
                                    statusClass(
                                        $request["status"] ?? ""
                                    );

                                $requestPriority =
                                    priorityClass(
                                        $request["priority"] ?? ""
                                    );

                                $customerName = trim(
                                    (string) (
                                        $request["name"] ?? ""
                                    )
                                );

                                $customerEmail = trim(
                                    (string) (
                                        $request["email"] ?? ""
                                    )
                                );
                                ?>

                                <tr>
                                    <td>
                                        <span class="request-id">
                                            #<?= escapeValue(
                                                $request["id"] ?? ""
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="customer-name">
                                            <?= escapeValue(
                                                $customerName !== ""
                                                    ? $customerName
                                                    : "Unknown customer"
                                            ) ?>
                                        </span>

                                        <?php if (
                                            $customerEmail !== ""
                                        ): ?>
                                            <span class="customer-email">
                                                <?= escapeValue(
                                                    $customerEmail
                                                ) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= escapeValue(
                                            $request["lodge"]
                                                ?? "Not provided"
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= escapeValue(
                                            $request["room_type"]
                                                ?? "Not provided"
                                        ) ?>
                                    </td>

                                    <td>
                                        <span
                                            class="badge
                                            status-<?= escapeValue(
                                                $requestStatus
                                            ) ?>"
                                        >
                                            <?= escapeValue(
                                                $request["status"]
                                                    ?? "Unknown"
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span
                                            class="badge
                                            priority-<?= escapeValue(
                                                $requestPriority
                                            ) ?>"
                                        >
                                            <?= escapeValue(
                                                $request["priority"]
                                                    ?? "Unknown"
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
    <?php if (empty($request["assigned_to"])): ?>
        <span class="assignment-empty">
            Unassigned
        </span>
    <?php else: ?>
        <?= escapeValue(
            $request["assigned_employee_name"]
                ?? "Unknown employee"
        ) ?>
    <?php endif; ?>
</td>

                                    <td>
                                        <?= escapeValue(
                                            formatDashboardDate(
                                                $request["created_at"]
                                                    ?? ""
                                            )
                                        ) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>