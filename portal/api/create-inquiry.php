<?php

require_once __DIR__ . "/../config/database.php";

$name = trim($_POST["name"] ?? "");
$email = trim($_POST["email"] ?? "");
$phone = trim($_POST["phone"] ?? "");
$lodge = trim($_POST["lodge"] ?? "");
$roomType = trim($_POST["room_type"] ?? "");
$bookingStart = $_POST["booking_start"] ?: null;
$bookingEnd = $_POST["booking_end"] ?: null;
$additionalInfo = trim($_POST["additional_information"] ?? "");

if ($name === "" || $email === "") {
    die("Name and email are required.");
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO contacts (name, email, phone)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE
            name = VALUES(name),
            phone = VALUES(phone)
    ");
    $stmt->execute([$name, $email, $phone]);

    $stmt = $pdo->prepare("SELECT id FROM contacts WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $contact = $stmt->fetch();
    $contactId = $contact["id"];

    $stmt = $pdo->prepare("
        INSERT INTO conversations (contact_id, status, last_message_at)
        VALUES (?, 'open', NOW())
    ");
    $stmt->execute([$contactId]);
    $conversationId = $pdo->lastInsertId();

    $stmt = $pdo->prepare("
        INSERT INTO messages (conversation_id, direction, message_text)
        VALUES (?, 'in', ?)
    ");
    $stmt->execute([$conversationId, $additionalInfo]);

    $stmt = $pdo->prepare("
        INSERT INTO requests (
            conversation_id,
            contact_id,
            lodge,
            room_type,
            booking_start,
            booking_end,
            additional_information,
            request_type,
            status,
            priority
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, 'booking', 'new', 'medium')
    ");
    $stmt->execute([
        $conversationId,
        $contactId,
        $lodge,
        $roomType,
        $bookingStart,
        $bookingEnd,
        $additionalInfo
    ]);

    header("Location: /inquiry.php?success=1");
    exit;

} catch (PDOException $e) {
    die("Error saving inquiry.");
}