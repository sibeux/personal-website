<?php
/*
 *  CONFIGURE EVERYTHING HERE
 */

// an email address that will be in the From field of the email.
$from = 'Demo contact form <sender@yourdomain.com>';

// an email address that will receive the email with the output of the form
$sendTo = 'Demo contact form <reciever@example.com>';

// subject of the email
$subject = 'New message from contact form';

// form field names and their translations.
// array variable name => Text to appear in the email
$fields = array('InputName' => 'Name', 'InputEmail' => 'Email', 'InputSubject' => 'Subject', 'InputMessage' => 'Message'); 

// message that will be displayed when everything is OK :)
$okMessage = 'Your message successfully submitted. Thank you, I will get back to you soon!';

// If something goes wrong, we will display this message.
$errorMessage = 'There was an error while submitting the form. Please try again later';

/*
 *  LET'S DO THE SENDING
 */

// Hide raw errors from users in production
error_reporting(0);

require_once('../database/db.php');

class Email {
    private $conn;

    function __construct($conn) {
        $this->conn = $conn;
    }

    function create($data) {
        $cleaned = [];
        foreach (['InputName', 'InputEmail', 'InputSubject', 'InputMessage'] as $key) {
            $value = $data[$key] ?? '';
            $value = is_array($value) ? trim(implode(',', $value)) : trim((string) $value);
            $cleaned[$key] = strlen($value) > 0 ? $value : null;
        }

        if ($cleaned['InputName'] === null || $cleaned['InputEmail'] === null || $cleaned['InputMessage'] === null) {
            throw new \InvalidArgumentException('Required fields are missing');
        }

        if (!filter_var($cleaned['InputEmail'], FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email address');
        }

        if (
            strlen($cleaned['InputName']) > 150 ||
            strlen($cleaned['InputEmail']) > 254 ||
            strlen((string) $cleaned['InputSubject']) > 255 ||
            strlen($cleaned['InputMessage']) > 5000
        ) {
            throw new \InvalidArgumentException('Input exceeds maximum length');
        }

        $query = "INSERT INTO email VALUES(?, ?, ?, ?, NULL)";
        $sql = $this->conn->prepare($query);
        if (!$sql) {
            error_log('Contact form prepare failed: ' . $this->conn->error);
            throw new \RuntimeException('Database error');
        }

        $sql->bind_param(
            "ssss",
            $cleaned['InputName'],
            $cleaned['InputEmail'],
            $cleaned['InputSubject'],
            $cleaned['InputMessage']
        );

        if (!$sql->execute()) {
            error_log('Contact form execute failed: ' . $sql->error);
            $sql->close();
            throw new \RuntimeException('Database error');
        }

        $sql->close();
    }
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || count($_POST) === 0) {
        throw new \Exception('Form is empty');
    }

    if (!$db) {
        throw new \RuntimeException('Database unavailable');
    }

    $email = new Email($db);
    $email->create($_POST);

    $responseArray = array('type' => 'success', 'message' => $okMessage);
} catch (\Exception $e) {
    http_response_code(400);
    $responseArray = array('type' => 'danger', 'message' => $errorMessage);
} finally {
    if (isset($db) && $db instanceof mysqli) {
        $db->close();
    }
}


// if requested by AJAX request return JSON response
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    $encoded = json_encode($responseArray);

    header('Content-Type: application/json');

    echo $encoded;
}
// else just display the message
else {
    echo htmlspecialchars($responseArray['message'], ENT_QUOTES, 'UTF-8');
}