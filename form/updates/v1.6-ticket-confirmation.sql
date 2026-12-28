-- Form Portal v1.6 - Ticket Registration Form confirmation message (database change only)
-- Run once in phpMyAdmin > your database > SQL. Only the Ticket Registration Form is changed.
SET NAMES utf8mb4;
UPDATE forms SET settings = JSON_SET(COALESCE(NULLIF(settings, ''), '{}'),
    '$.success_message', '<h3>Thank You for Registering Your Ticket</h3><p>Your ticket registration for AlKitab Event 2027 has been successfully submitted.</p><p>Our Event Organizing Team will review your submission and may contact you if any additional information is required.</p><hr><h4>Important Guidelines for Event Attendees</h4><ul><li>Please arrive on time at <strong>04:00 p.m.</strong> and join us for Salat Al-‘Asr with Jama‘ah, followed by a pleasant gathering with delicious starters until Salat Al-Maghrib at <strong>05:40 p.m.</strong></li><li>Please bring your ticket, as it will be checked and required for entry into the hall.</li><li>Please refrain from occupying tables marked <strong>RESERVED</strong>.</li><li>Kindly cooperate with our volunteers and follow their instructions.</li><li>Please maintain silence in the hall during the formal program following Salat Al-Maghrib.</li><li>A separate children’s program will also be available. Please inquire at the ticket counter for further details.</li></ul><hr>',
    '$.success_footer', '<p>We sincerely appreciate your participation and support. Your presence will be a source of encouragement for the students and teachers of the Qur’an.</p><p><strong>Jazakum Allahu Khayran!</strong></p>',
    '$.success_icon', '1',
    '$.success_icon_style', 'outline',
    '$.success_icon_color', '#138a3e',
    '$.show_reference', '0',
    '$.show_home_button', '1',
    '$.home_button_text', 'Return to Homepage',
    '$.show_again_button', '1',
    '$.again_button_text', 'Register More Tickets')
WHERE slug = 'ticket-registration';

INSERT INTO settings (setting_key, setting_value) VALUES ('db_version', '5')
ON DUPLICATE KEY UPDATE setting_value = '5';
