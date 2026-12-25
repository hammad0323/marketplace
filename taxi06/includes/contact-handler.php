<?php
/* =========================================================
   Contact form: checks the message, saves it in the database
   (Admin > Messages) and e-mails it to the address in
   Admin > Site Settings. Returns the state for the form.
   ========================================================= */
function contact_form_state(): array {
    if (isset($_GET['envoye'])) return ['sent' => true];
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return [];

    $clean = fn($k, $max) => mb_substr(trim(str_replace(["\r", "\0"], '', (string)($_POST[$k] ?? ''))), 0, $max);
    $v = [
        'name'    => preg_replace('/\s+/', ' ', $clean('name', 120)),
        'phone'   => preg_replace('/[^0-9+().\- ]/', '', $clean('phone', 40)),
        'email'   => $clean('email', 160),
        'subject' => preg_replace('/\s+/', ' ', $clean('subject', 120)),
        'message' => $clean('message', 3000),
    ];
    $errors = [];

    // spam protection: hidden field, form token, max 5 messages per hour per visitor
    if (trim((string)($_POST['website'] ?? '')) !== '') return ['sent' => true];
    if (!hash_equals(front_csrf(), (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'La page a expiré, veuillez renvoyer le formulaire.';
    }
    $_SESSION['contact_times'] = array_values(array_filter($_SESSION['contact_times'] ?? [], fn($t) => $t > time() - 3600));
    if (count($_SESSION['contact_times']) >= 5) $errors[] = 'Trop de messages envoyés. Appelez-nous au ' . setting('phone') . '.';

    if ($v['name'] === '') $errors[] = 'Indiquez votre nom.';
    if ($v['message'] === '') $errors[] = 'Écrivez votre message.';
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Le courriel n\'est pas valide.';
    if ($v['email'] === '' && strlen(preg_replace('/\D/', '', $v['phone'])) < 7) $errors[] = 'Indiquez un téléphone ou un courriel pour la réponse.';

    if ($errors) return ['values' => $v, 'errors' => $errors];

    db()->prepare('INSERT INTO messages (name, phone, email, subject, message, ip) VALUES (?,?,?,?,?,?)')
        ->execute([$v['name'], $v['phone'], $v['email'], $v['subject'], $v['message'], substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45)]);
    $_SESSION['contact_times'][] = time();

    // e-mail (works when the hosting allows PHP mail(); the message is saved in the admin anyway)
    $to = setting('contact_email') ?: setting('email');
    if ($to && filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $host = preg_replace('/[^a-z0-9.-]/i', '', preg_replace('/^www\./i', '', explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0])) ?: 'localhost';
        $body = "Nouveau message depuis le site web Taxi 06\n\n"
              . "Nom : {$v['name']}\nTéléphone : {$v['phone']}\nCourriel : {$v['email']}\nSujet : {$v['subject']}\n\n"
              . $v['message'] . "\n\n— Envoyé le " . date('Y-m-d H:i') . ' depuis ' . site_url('contact.php');
        $headers = "From: Taxi 06 <noreply@$host>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
        if ($v['email'] !== '') $headers .= "\r\nReply-To: " . $v['email'];
        $subject = '=?UTF-8?B?' . base64_encode('Site web : ' . ($v['subject'] ?: 'Nouveau message') . ' – ' . $v['name']) . '?=';
        @mail($to, $subject, $body, $headers);
    }
    header('Location: ' . base_path() . 'contact.php?envoye=1#formulaire', true, 303);
    exit;
}
