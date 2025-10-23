<?php
require_once dirname(__DIR__, 1) . '/vendor/autoload.php';
require_once dirname(__DIR__, 1) . '/conexao.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;


function criarEmail($type, $payload){

    global $pdo;
    
    $stmt = $pdo->prepare("INSERT INTO jobs (type, payload, status) VALUES (?, ?, 'pending')");
    $stmt->execute([$type, json_encode($payload)]);
    return $pdo->lastInsertId();
}


function enviarEmail($destinatario, $assunto, $mensagem)
{
    
    $mail = new PHPMailer(true);

    try {
        // Configurações do servidor SMTP
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'borsatole@gmail.com';
        $mail->Password = 'kmwa brdi igxt laqk';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->CharSet = 'UTF-8';
        $mail->Port = 465;

        $mail->setFrom('borsatole@gmail.com', 'Pointer Avisos');
        $mail->addAddress($destinatario, 'Pointer Sindico');

        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body = $mensagem;
        $mail->AltBody = 'Esse é um email enviado com PHPMailer';

        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
        // echo "Erro ao enviar o email: {$mail->ErrorInfo}";
    }

}

?>