<?php
$success = isset($_GET["success"]);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Great Lake Safaris Inquiry</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f5; padding: 30px; }
        form { background: white; padding: 25px; max-width: 600px; border-radius: 8px; }
        input, textarea, select { width: 100%; padding: 10px; margin: 8px 0 16px; }
        button { background: #1e3a5f; color: white; padding: 12px 18px; border: none; cursor: pointer; }
        .success { background: #d4edda; padding: 12px; margin-bottom: 20px; }
    </style>
</head>
<body>

<h1>Plan Your Safari</h1>

<?php if ($success): ?>
    <div class="success">Thank you. Your inquiry has been submitted.</div>
<?php endif; ?>

<form method="POST" action="/api/create-inquiry.php">
    <label>Name</label>
    <input type="text" name="name" required>

    <label>Email</label>
    <input type="email" name="email" required>

    <label>Phone</label>
    <input type="text" name="phone">

    <label>Lodge</label>
    <input type="text" name="lodge" placeholder="Example: Bwindi Lodge">

    <label>Room Type</label>
    <input type="text" name="room_type" placeholder="Example: Luxury">

    <label>Booking Start</label>
    <input type="date" name="booking_start">

    <label>Booking End</label>
    <input type="date" name="booking_end">

    <label>Additional Information</label>
    <textarea name="additional_information" rows="5"></textarea>

    <button type="submit">Submit Inquiry</button>
</form>

</body>
</html>