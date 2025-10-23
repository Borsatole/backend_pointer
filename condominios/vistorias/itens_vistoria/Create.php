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


$tabelabd = 'vistoria_itens_condominio';

$data = json_decode(file_get_contents("php://input"), true);

$id_condominio = isset($data['id_condominio']) ?
    intval($data['id_condominio']) : null;

$nome_item = isset($data['nome_item']) ?
    trim($data['nome_item']) : '';

$periodo_dias = isset($data['periodo_dias']) ?
    trim($data['periodo_dias']) : null;



if (!$id_condominio || !$nome_item) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Campos obrigatórios faltando"]);
    exit();
}

try {
    global $pdo;

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS vistoria_itens_condominio (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_condominio INT NOT NULL,
        nome_item VARCHAR(255) NOT NULL,
        periodo_dias INT DEFAULT 30 NULL,
        ultima_vistoria DATETIME NULL,
        situacao ENUM('Conforme', 'Defeito', 'Pendente', 'Não Verificado') DEFAULT 'Não Verificado',
        data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP,
        data_atualizacao DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (id_condominio) REFERENCES condominios(id)
            ON DELETE CASCADE
            ON UPDATE CASCADE
    )
");

    $sql = "INSERT INTO $tabelabd (id_condominio, nome_item, periodo_dias) 
            VALUES (:id_condominio, :nome_item, :periodo_dias)";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id_condominio', $id_condominio);
    $stmt->bindParam(':nome_item', $nome_item);
    $stmt->bindParam(':periodo_dias', $periodo_dias);
    $stmt->execute();

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "Item de vistoria cadastrado com sucesso"
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erro ao cadastrar item de vistoria: " . $e->getMessage()
    ]);
}
