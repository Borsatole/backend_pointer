<?php
require_once dirname(__DIR__, 3) . '/vendor/autoload.php';
require_once dirname(__DIR__, 3) . '/middlewares/Autenticacao.php';
require_once dirname(__DIR__, 3) . '/middlewares/lentidao-teste-api.php';
require_once dirname(__DIR__, 3) . '/conexao.php';

// Verifica método
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Método não permitido"]);
    exit();
}

$tabelabd = 'vistorias';

$data = json_decode(file_get_contents("php://input"), true);

$id_condominio = isset($data['id_condominio']) ?
    intval($data['id_condominio']) : null;

$data_vistoria = isset($data['data_vistoria']) ?
    trim($data['data_vistoria']) : '';

$supervisor = isset($data['responsavel']) ?
    trim($data['responsavel']) : null;

$observacao_geral = isset($data['observacao_geral']) ?
    trim($data['observacao_geral']) : null;

if (!$id_condominio) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Campos obrigatórios faltando"]);
    exit();
}

try {
    global $pdo;

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS vistorias (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_condominio INT NOT NULL,
        data_vistoria DATE NOT NULL,
        responsavel VARCHAR(100) NOT NULL,
        observacao_geral TEXT,
        criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
        data_atualizacao DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (id_condominio) REFERENCES condominios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
    )
");

    $sql = "INSERT INTO $tabelabd (id_condominio, data_vistoria, responsavel , observacao_geral) 
            VALUES (:id_condominio, :data_vistoria, :responsavel, :observacao_geral)";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id_condominio', $id_condominio);
    $stmt->bindParam(':data_vistoria', $data_vistoria);
    $stmt->bindParam(':responsavel', $supervisor);
    $stmt->bindParam(':observacao_geral', $observacao_geral);
    $stmt->execute();

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "Vistoria cadastrada com sucesso"
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erro ao cadastrar item de vistoria: " . $e->getMessage()
    ]);
}
