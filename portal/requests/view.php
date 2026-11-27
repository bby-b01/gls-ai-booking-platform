<?php

/*
 * This file is included by dashboard.php.
 *
 * The current request is provided through the $request variable.
 * It should not be opened directly in the browser yet.
 */

if (!isset($request) || !is_array($request)) {
    return;
}

$notes = [];
$notesError = null;

$conversations = [];
$conversationsError = null;

try {
    $notesStatement = $pdo->prepare(
        "SELECT
            id,
            note_text,
            created_at
         FROM request_notes
         WHERE request_id = ?
         ORDER BY created_at DESC, id DESC"
    );

    $notesStatement->execute([
        $request["id"]
    ]);

    $notes = $notesStatement->fetchAll();

} catch (PDOException $e) {
    $notesError = "Could not load internal notes.";
}

/*
 * Load all conversations and messages connected to the customer.
 *
 * Requests and conversations are both connected through contact_id.
 * Messages are then connected through conversation_id.
 *
 * LEFT JOIN is used so a conversation can still appear even when it
 * does not contain any messages yet.
 */

$contactId = $request["contact_id"] ?? null;

if ($contactId !== null && $contactId !== "") {
    try {
        $conversationStatement = $pdo->prepare(
            "SELECT
                conversations.id AS conversation_id,
                conversations.status AS conversation_status,
                conversations.created_at AS conversation_created_at,
                messages.id AS message_id,
                messages.direction,
                messages.message_text,
                messages.created_at AS message_created_at
             FROM conversations
             LEFT JOIN messages
                ON messages.conversation_id = conversations.id
             WHERE conversations.contact_id = ?
             ORDER BY
                conversations.created_at ASC,
                conversations.id ASC,
                messages.created_at ASC,
                messages.id ASC"
        );

        $conversationStatement->execute([
            $contactId
        ]);

        $conversationRows = $conversationStatement->fetchAll();

        /*
         * Group the flat SQL results by conversation ID.
         *
         * A database JOIN returns one row for each message. Grouping the
         * rows here allows the page to display each conversation once,
         * with its messages nested underneath it.
         */

        foreach ($conversationRows as $conversationRow) {
            $conversationId =
                $conversationRow["conversation_id"] ?? null;

            if ($conversationId === null) {
                continue;
            }

            if (!isset($conversations[$conversationId])) {
                $conversations[$conversationId] = [
                    "id" => $conversationId,
                    "status" =>
                        $conversationRow["conversation_status"] ?? "",
                    "created_at" =>
                        $conversationRow["conversation_created_at"] ?? "",
                    "messages" => []
                ];
            }

            $messageId = $conversationRow["message_id"] ?? null;

            if ($messageId !== null) {
                $conversations[$conversationId]["messages"][] = [
                    "id" => $messageId,
                    "direction" =>
                        $conversationRow["direction"] ?? "",
                    "message_text" =>
                        $conversationRow["message_text"] ?? "",
                    "created_at" =>
                        $conversationRow["message_created_at"] ?? ""
                ];
            }
        }

    } catch (PDOException $e) {
        $conversationsError =
            "Could not load conversation history.";
    }
}

$requestId = $request["id"] ?? "";
$customerName = trim($request["name"] ?? "");
$customerEmail = trim($request["email"] ?? "");
$customerPhone = trim($request["phone"] ?? "");
$lodge = trim($request["lodge"] ?? "");
$roomType = trim($request["room_type"] ?? "");
$status = trim($request["status"] ?? "");
$priority = trim($request["priority"] ?? "");
$createdAt = trim($request["created_at"] ?? "");
$additionalInformation = trim(
    $request["additional_information"] ?? ""
);

?>

<div class="details-panel">
    <h3>
        Request #<?= htmlspecialchars($requestId) ?> Employee Workspace
    </h3>

    <div class="workspace-grid">
        <section class="workspace-section">
            <h4>Customer Information</h4>

            <dl class="details-list">
                <dt>Name</dt>
                <dd>
                    <?= htmlspecialchars(
                        $customerName !== ""
                            ? $customerName
                            : "Not provided"
                    ) ?>
                </dd>

                <dt>Email</dt>
                <dd>
                    <?= htmlspecialchars(
                        $customerEmail !== ""
                            ? $customerEmail
                            : "Not provided"
                    ) ?>
                </dd>

                <dt>Phone</dt>
                <dd>
                    <?= htmlspecialchars(
                        $customerPhone !== ""
                            ? $customerPhone
                            : "Not provided"
                    ) ?>
                </dd>
            </dl>
        </section>

        <section class="workspace-section">
            <h4>Safari Request</h4>

            <dl class="details-list">
                <dt>Lodge</dt>
                <dd>
                    <?= htmlspecialchars(
                        $lodge !== ""
                            ? $lodge
                            : "Not provided"
                    ) ?>
                </dd>

                <dt>Room Type</dt>
                <dd>
                    <?= htmlspecialchars(
                        $roomType !== ""
                            ? $roomType
                            : "Not provided"
                    ) ?>
                </dd>

                <dt>Created</dt>
                <dd>
                    <?= htmlspecialchars(
                        $createdAt !== ""
                            ? $createdAt
                            : "Unknown"
                    ) ?>
                </dd>

                <dt>Status</dt>
                <dd>
                    <?= htmlspecialchars(
                        $status !== ""
                            ? ucfirst($status)
                            : "Unknown"
                    ) ?>
                </dd>

                <dt>Priority</dt>
                <dd>
                    <?= htmlspecialchars(
                        $priority !== ""
                            ? ucfirst($priority)
                            : "Unknown"
                    ) ?>
                </dd>
            </dl>
        </section>

        <section class="workspace-section full-width">
            <h4>Additional Information</h4>

            <p>
                <?= htmlspecialchars(
                    $additionalInformation !== ""
                        ? $additionalInformation
                        : "No additional information provided."
                ) ?>
            </p>
        </section>

        <section class="workspace-section">
    <h4>Internal Notes</h4>

    <?php if ($notesError !== null): ?>
        <p class="notes-error">
            <?= htmlspecialchars($notesError) ?>
        </p>

    <?php elseif (empty($notes)): ?>
        <p class="placeholder-message">
            No internal notes yet.
        </p>

    <?php else: ?>
        <div class="notes-list">
            <?php foreach ($notes as $note): ?>
                <article class="note-item">
                    <p class="note-text">
                        <?= nl2br(
                            htmlspecialchars($note["note_text"] ?? "")
                        ) ?>
                    </p>

                    <time class="note-date">
                        <?= htmlspecialchars(
                            $note["created_at"] ?? ""
                        ) ?>
                    </time>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form
        class="note-form"
        method="POST"
        action="/requests/notes.php"
    >
        <input
            type="hidden"
            name="request_id"
            value="<?= htmlspecialchars($requestId) ?>"
        >

        <label for="note-<?= htmlspecialchars($requestId) ?>">
            Add internal note
        </label>

        <textarea
            id="note-<?= htmlspecialchars($requestId) ?>"
            name="note_text"
            rows="4"
            maxlength="2000"
            required
        ></textarea>

        <button type="submit">
            Add Note
        </button>
    </form>
</section>

        <section class="workspace-section">
    <h4>Conversation History</h4>

    <?php if ($conversationsError !== null): ?>
        <p class="conversation-error">
            <?= htmlspecialchars($conversationsError) ?>
        </p>

    <?php elseif (empty($conversations)): ?>
        <p class="placeholder-message">
            No conversation history is available for this customer.
        </p>

    <?php else: ?>
        <div class="conversation-list">
            <?php foreach ($conversations as $conversation): ?>
                <section class="conversation-item">
                    <header class="conversation-header">
                        <span>
                            Conversation #<?= htmlspecialchars($conversation["id"]) ?>
                        </span>

                        <span class="conversation-status">
                            <?= htmlspecialchars(
                                ucfirst($conversation["status"] ?: "unknown")
                            ) ?>
                        </span>
                    </header>

                    <?php if (!empty($conversation["created_at"])): ?>
                        <p class="conversation-created">
                            Started:
                            <?= htmlspecialchars($conversation["created_at"]) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (empty($conversation["messages"])): ?>

                        <p class="placeholder-message">
                            This conversation has no stored messages yet.
                        </p>

                    <?php else: ?>

                        <div class="message-list">

                            <?php foreach ($conversation["messages"] as $message): ?>

                                <?php
                                $direction = strtolower(trim($message["direction"] ?? ""));
                                $label = $direction === "out"
                                    ? "GLS Team"
                                    : "Customer";
                                ?>

                                <article class="message-item">
                                    <div class="message-meta">
                                        <strong><?= htmlspecialchars($label) ?></strong>

                                        <?php if (!empty($message["created_at"])): ?>
                                            <time>
                                                <?= htmlspecialchars($message["created_at"]) ?>
                                            </time>
                                        <?php endif; ?>
                                    </div>

                                    <p class="message-text">
                                        <?= nl2br(
                                            htmlspecialchars(
                                                trim($message["message_text"] ?? "")
                                                    ?: "[Empty message]"
                                            )
                                        ) ?>
                                    </p>

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </section>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>
    </div>
</div>