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

$tabelabd = 'vistoria_itens_vistoriados';

$data = json_decode(file_get_contents("php://input"), true);

// Valida se veio um array
if (!is_array($data) || empty($data)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Nenhum item enviado"]);
    exit();
}

try {
    global $pdo;

    // Cria tabela se não existir
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS vistoria_itens_vistoriados (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_vistoria INT NOT NULL,
            id_item_condominio INT NOT NULL,
            situacao_encontrada ENUM('Conforme', 'Defeito', 'Pendente', 'Não Verificado') DEFAULT 'Não Verificado',
            observacoes TEXT,
            FOREIGN KEY (id_vistoria) REFERENCES vistorias(id)
            ON DELETE CASCADE
            ON UPDATE CASCADE,
            FOREIGN KEY (id_item_condominio) REFERENCES vistoria_itens_condominio(id)
            ON DELETE CASCADE
            ON UPDATE CASCADE
        )
    ");

    $sql = "INSERT INTO $tabelabd (id_vistoria, id_item_condominio, situacao_encontrada, observacoes) 
            VALUES (:id_vistoria, :id_item_condominio, :situacao_encontrada, :observacoes)";
    $stmt = $pdo->prepare($sql);

    // Loop para cada item do array
    foreach ($data as $item) {
        $id_vistoria = isset($item['id_vistoria']) ? intval($item['id_vistoria']) : null;
        $id_item_condominio = isset($item['id_item_condominio']) ? intval($item['id_item_condominio']) : null;
        $situacao_encontrada = isset($item['situacao_encontrada']) ? trim($item['situacao_encontrada']) : 'Não Verificado';
        $observacoes = isset($item['observacoes']) ? trim($item['observacoes']) : null;

        if (!$id_vistoria || !$id_item_condominio) {
            continue; // pula item inválido
        }

        $stmt->bindParam(':id_vistoria', $id_vistoria);
        $stmt->bindParam(':id_item_condominio', $id_item_condominio);
        $stmt->bindParam(':situacao_encontrada', $situacao_encontrada);
        $stmt->bindParam(':observacoes', $observacoes);
        $stmt->execute();
    }

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "Itens registrados com sucesso"
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erro ao Registrar: " . $e->getMessage()
    ]);
}


