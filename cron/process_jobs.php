<?php
require_once dirname(__DIR__, 1) . '/vendor/autoload.php';
require_once dirname(__DIR__, 1) . '/E-mail/functions.php';
require_once dirname(__DIR__, 1) . '/conexao.php';




// if (php_sapi_name() !== 'cli') {
//     http_response_code(403);
//     die('Acesso negado.');
// }



// Pegar uma tarefa pendente
$stmt = $pdo->query("SELECT * FROM jobs WHERE status='pending' LIMIT 1");
$job = $stmt->fetch(PDO::FETCH_ASSOC);

if ($job) {
    $pdo->prepare("UPDATE jobs SET status='processing' WHERE id=?")->execute([$job['id']]);
    $data = json_decode($job['payload'], true);

    switch ($job['type']) {
        case 'email':
            $success = enviarEmail($data['to'], $data['subject'], $data['body']);
            break;
    }

    $newStatus = $success ? 'done' : 'error';
    $pdo->prepare("UPDATE jobs SET status=? WHERE id=?")->execute([$newStatus, $job['id']]);
} else {
    echo "Nenhuma tarefa pendente encontrada.";
}
