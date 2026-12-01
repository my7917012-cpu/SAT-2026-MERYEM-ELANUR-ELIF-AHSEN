<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . "/../vendor/autoload.php";

$mailAyar = require __DIR__ . "/mail_ayar.php";

function mailGonder($alici, $konu, $mesaj)
{
    global $mailAyar;

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = "smtp.gmail.com";
        $mail->SMTPAuth = true;

        $mail->Username = $mailAyar["eposta"];
        $mail->Password = str_replace(" ", "", $mailAyar["uygulama_sifresi"]);

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;

        $mail->CharSet = "UTF-8";

        $mail->setFrom(
            $mailAyar["eposta"],
            $mailAyar["gonderen_adi"]
        );

        $mail->addAddress($alici);

        $mail->isHTML(true);
        $mail->Subject = $konu;
        $mail->Body = $mesaj;

        $mail->send();

        return true;

    } catch (Exception $e) {
        error_log("E-posta gönderim hatası: " . $mail->ErrorInfo);
        return false;
    }
}