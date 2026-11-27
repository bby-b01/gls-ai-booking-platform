<?php

require_once __DIR__ . "/config/database.php";

$search = trim($_GET["search"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");
$priorityFilter = trim($_GET["priority"] ?? "");

try {
    $sql = "
    SELECT
        requests.id,
        requests.contact_id,
        requests.status,
        requests.priority,
    requests.assigned_to,
        requests.lodge,
        requests.room_type,
        requests.additional_information,
        requests.created_at,
        contacts.name,
        contacts.email,
        contacts.phone
    FROM requests
        LEFT JOIN contacts
            ON requests.contact_id = contacts.id
        WHERE 1 = 1
    ";

    $params = [];

    if ($search !== "") {
        $sql .= "
            AND (
                contacts.name LIKE ?
                OR contacts.email LIKE ?
                OR contacts.phone LIKE ?
                OR requests.lodge LIKE ?
                OR requests.room_type LIKE ?
            )
        ";

        $searchTerm = "%" . $search . "%";
        $params = array_merge($params, [
            $searchTerm,
            $searchTerm,
            $searchTerm,
            $searchTerm,
            $searchTerm
        ]);
    }

    if ($statusFilter !== "") {
        $sql .= " AND requests.status = ?";
        $params[] = $statusFilter;
    }

    if ($priorityFilter !== "") {
        $sql .= " AND requests.priority = ?";
        $params[] = $priorityFilter;
    }

    $sql .= " ORDER BY requests.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $requests = $stmt->fetchAll();

} catch (PDOException $e) {
    $requests = [];
    $error = "Could not load requests.";
}

$employees = [];
$employeesError = null;

try {
    $employeeStatement = $pdo->query(
        "SELECT
            id,
            name,
            email,
            role
         FROM employees
         ORDER BY
            role = 'admin' DESC,
            name ASC"
    );

    $employees = $employeeStatement->fetchAll();

} catch (PDOException $e) {
    $employeesError = "Could not load employees.";
}

function badgeClass($type, $value) {
    return strtolower($type . "-" . $value);
}

?>

<!DOCTYPE html>
<html>
<head>
    <title>GLS Employee Dashboard</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f8;
            padding: 30px;
            color: #222;
        }

        h1 {
            color: #1e3a5f;
            margin-bottom: 5px;
        }

        .subtitle {
            color: #666;
            margin-bottom: 25px;
        }

        .toolbar {
            background: white;
            padding: 16px;
            margin-bottom: 20px;
            border-radius: 8px;
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
        }

        .toolbar input,
        .toolbar select {
            padding: 9px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        .toolbar button,
        .clear-link {
            background: #1e3a5f;
            color: white;
            padding: 9px 12px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            cursor: pointer;
        }

        .clear-link {
            background: #777;
        }

        .summary {
            margin-bottom: 15px;
            color: #444;
            font-weight: bold;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
        }

        th, td {
            padding: 12px;
            border: 1px solid #ddd;
            text-align: left;
            vertical-align: top;
        }

        th {
            background: #1e3a5f;
            color: white;
        }

        tr:nth-child(even) {
            background: #fafafa;
        }

        .badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: bold;
        }

        .status-new {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-open {
            background: #ffedd5;
            color: #c2410c;
        }

        .status-pending {
            background: #ede9fe;
            color: #6d28d9;
        }

        .status-closed {
            background: #dcfce7;
            color: #15803d;
        }

        .priority-low {
            background: #e5e7eb;
            color: #374151;
        }

        .priority-medium {
            background: #fef3c7;
            color: #92400e;
        }

        .priority-high {
            background: #fee2e2;
            color: #b91c1c;
        }

        .error {
            background: #ffe2e2;
            color: #8a0000;
            padding: 12px;
            margin-bottom: 20px;
            border: 1px solid #cc0000;
        }

        .action-form select,
        .action-form button {
            padding: 6px;
            margin: 3px 0;
            width: 100%;
        }

        .action-form button {
            background: #1e3a5f;
            color: white;
            border: none;
            cursor: pointer;
        }

        .action-form button:hover {
            background: #14283f;
        }

    .assignment-error {
    display: block;
    padding: 6px;
    color: #a64235;
    font-size: 12px;
    font-weight: bold;
}

.action-form select:disabled {
    cursor: not-allowed;
    background: #f3f4f6;
    color: #333;
    opacity: 1;
}

        .empty {
            text-align: center;
            color: #777;
            padding: 25px;
        }

        .details-toggle {
            background: #475569;
            color: white;
            border: none;
            cursor: pointer;
            padding: 7px;
            margin-top: 6px;
            width: 100%;
            border-radius: 3px;
        }

        .details-toggle:hover {
            background: #334155;
        }

        .details-row {
            display: none;
        }

        .details-row.is-open {
            display: table-row;
        }

        .details-cell {
            padding: 0;
            background: #eef2f7;
        }

        .details-panel {
            padding: 20px;
            border-left: 4px solid #1e3a5f;
        }

        .details-panel h3 {
            margin-top: 0;
            margin-bottom: 15px;
            color: #1e3a5f;
        }

        .workspace-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .workspace-section {
            background: white;
            border: 1px solid #d7dee7;
            border-radius: 7px;
            padding: 16px;
        }

        .workspace-section.full-width {
            grid-column: 1 / -1;
        }

        .workspace-section h4 {
            margin: 0 0 14px;
            color: #1e3a5f;
            font-size: 16px;
        }

        .workspace-section p {
            margin: 0;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .details-list {
            display: grid;
            grid-template-columns: 140px 1fr;
            gap: 9px 14px;
            margin: 0;
        }

        .details-list dt {
            color: #555;
            font-weight: bold;
        }

        .details-list dd {
            margin: 0;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .placeholder-message {
            color: #6b7280;
            font-style: italic;
        }

        @media (max-width: 800px) {
            .workspace-grid {
                grid-template-columns: 1fr;
            }

            .workspace-section.full-width {
                grid-column: auto;
            }

            .details-list {
                grid-template-columns: 1fr;
                gap: 4px;
            }

            .details-list dd {
                margin-bottom: 10px;
            }
        }
    </style>
</head>

<body>

    <h1>Great Lake Safaris — Employee Dashboard</h1>
    <div class="subtitle">Manage safari inquiries, priorities, and request status.</div>

    <?php if (!empty($error)): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form class="toolbar" method="GET" action="/dashboard.php">
        <input
            type="text"
            name="search"
            placeholder="Search name, email, phone, lodge..."
            value="<?= htmlspecialchars($search) ?>"
        >

        <select name="status">
            <option value="">All Statuses</option>
            <option value="new" <?= $statusFilter === "new" ? "selected" : "" ?>>New</option>
            <option value="open" <?= $statusFilter === "open" ? "selected" : "" ?>>Open</option>
            <option value="pending" <?= $statusFilter === "pending" ? "selected" : "" ?>>Pending</option>
            <option value="closed" <?= $statusFilter === "closed" ? "selected" : "" ?>>Closed</option>
        </select>

        <select name="priority">
            <option value="">All Priorities</option>
            <option value="low" <?= $priorityFilter === "low" ? "selected" : "" ?>>Low</option>
            <option value="medium" <?= $priorityFilter === "medium" ? "selected" : "" ?>>Medium</option>
            <option value="high" <?= $priorityFilter === "high" ? "selected" : "" ?>>High</option>
        </select>

        <button type="submit">Filter</button>
        <a class="clear-link" href="/dashboard.php">Clear</a>
    </form>

    <div class="summary">
        Showing <?= count($requests) ?> request<?= count($requests) === 1 ? "" : "s" ?>.
    </div>

    <table>
        <tr>
            <th>ID</th>
            <th>Customer</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Lodge</th>
            <th>Room Type</th>
            <th>Status</th>
            <th>Priority</th>
            <th>Date</th>
            <th>Actions</th>
        </tr>

        <?php if (empty($requests)): ?>
            <tr>
                <td class="empty" colspan="10">No requests found.</td>
            </tr>
        <?php endif; ?>

        <?php foreach ($requests as $request): ?>
            <tr>
                <td><?= htmlspecialchars($request["id"] ?? "") ?></td>
                <td><?= htmlspecialchars($request["name"] ?? "") ?></td>
                <td><?= htmlspecialchars($request["email"] ?? "") ?></td>
                <td><?= htmlspecialchars($request["phone"] ?? "") ?></td>
                <td><?= htmlspecialchars($request["lodge"] ?? "") ?></td>
                <td><?= htmlspecialchars($request["room_type"] ?? "") ?></td>

                <td>
                    <span class="badge <?= badgeClass("status", $request["status"] ?? "") ?>">
                        <?= htmlspecialchars(ucfirst($request["status"] ?? "")) ?>
                    </span>
                </td>

                <td>
                    <span class="badge <?= badgeClass("priority", $request["priority"] ?? "") ?>">
                        <?= htmlspecialchars(ucfirst($request["priority"] ?? "")) ?>
                    </span>
                </td>

                <td><?= htmlspecialchars($request["created_at"] ?? "") ?></td>

                <td>
                    <form class="action-form" method="POST" action="/api/update-request.php">
                        <input
                            type="hidden"
                            name="id"
                            value="<?= htmlspecialchars($request["id"] ?? "") ?>"
                        >

                        <select name="status">
                            <option value="new" <?= ($request["status"] ?? "") === "new" ? "selected" : "" ?>>New</option>
                            <option value="open" <?= ($request["status"] ?? "") === "open" ? "selected" : "" ?>>Open</option>
                            <option value="pending" <?= ($request["status"] ?? "") === "pending" ? "selected" : "" ?>>Pending</option>
                            <option value="closed" <?= ($request["status"] ?? "") === "closed" ? "selected" : "" ?>>Closed</option>
                        </select>

                        <select name="priority">
                            <option value="low" <?= ($request["priority"] ?? "") === "low" ? "selected" : "" ?>>Low</option>
                            <option value="medium" <?= ($request["priority"] ?? "") === "medium" ? "selected" : "" ?>>Medium</option>
                            <option value="high" <?= ($request["priority"] ?? "") === "high" ? "selected" : "" ?>>High</option>
                        </select>

            <?php if ($employeesError !== null): ?>
    <div class="assignment-error">
        <?= htmlspecialchars($employeesError) ?>
    </div>

<?php elseif (empty($employees)): ?>
    <select disabled>
        <option>No employees available</option>
    </select>

<?php else: ?>
    <select name="assigned_to">
        <option value="">Unassigned</option>

        <?php foreach ($employees as $employee): ?>
            <?php
            $employeeId = (string) ($employee["id"] ?? "");
            $assignedEmployeeId = (string) (
                $request["assigned_to"] ?? ""
            );
            ?>

            <option
                value="<?= htmlspecialchars($employeeId) ?>"
                <?= $assignedEmployeeId === $employeeId
                    ? "selected"
                    : "" ?>
            >
                <?= htmlspecialchars(
                    $employee["name"] ?? "Unknown employee"
                ) ?>
            </option>
        <?php endforeach; ?>
    </select>
<?php endif; ?>

                        <button type="submit">Update</button>
                    </form>

                    <button
                        type="button"
                        class="details-toggle"
                        data-details-id="request-details-<?= htmlspecialchars($request["id"] ?? "") ?>"
                        aria-expanded="false"
                    >
                        View Details
                    </button>
                </td>
            </tr>

            <tr
                id="request-details-<?= htmlspecialchars($request["id"] ?? "") ?>"
                class="details-row"
            >
                <td class="details-cell" colspan="10">
                    <?php require __DIR__ . "/requests/view.php"; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>


    <script>
        document.querySelectorAll(".details-toggle").forEach((button) => {
            button.addEventListener("click", () => {
                const detailsId = button.dataset.detailsId;
                const detailsRow = document.getElementById(detailsId);

                if (!detailsRow) {
                    console.error("Could not find details row:", detailsId);
                    return;
                }

                const isOpen = detailsRow.classList.toggle("is-open");

                button.setAttribute("aria-expanded", isOpen ? "true" : "false");
                button.textContent = isOpen ? "Hide Details" : "View Details";
            });
        });
    </script>

</body>
</html>