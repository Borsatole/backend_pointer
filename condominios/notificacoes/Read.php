<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/middlewares/Autenticacao.php';
require_once dirname(__DIR__, 2) . '/middlewares/lentidao-teste-api.php';
require_once dirname(__DIR__, 2) . '/conexao.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Método não permitido"]);
    exit();
}

$tabelabd = 'notificacoes';
global $pdo;

try {
    // -------------------------------
    // 1. Definição de filtros
    // -------------------------------
    $filtrosPermitidos = ['id_condominio', 'data_minima', 'data_maxima'];
    $filtros = [];
    $parametros = [];

    foreach ($filtrosPermitidos as $campo) {
        if (!empty($_GET[$campo])) {
            $valor = trim($_GET[$campo]);

            if ($campo === 'id_condominio') {
                if (!is_numeric($valor)) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Campo $campo deve ser numérico"]);
                    exit();
                }
                $filtros[] = "$campo = :$campo";
                $parametros[$campo] = ['valor' => (int)$valor, 'tipo' => PDO::PARAM_INT];
            } elseif ($campo === 'data_minima') {
                $filtros[] = "data_criacao >= :$campo";
                $parametros[$campo] = ['valor' => $valor, 'tipo' => PDO::PARAM_STR];
            } elseif ($campo === 'data_maxima') {
                $filtros[] = "data_criacao <= :$campo";
                $parametros[$campo] = ['valor' => $valor, 'tipo' => PDO::PARAM_STR];
            }
        }
    }

    $where = $filtros ? "WHERE " . implode(" AND ", $filtros) : "";

    // -------------------------------
    // 2. Buscar notificações
    // -------------------------------
    $stmt = $pdo->prepare("SELECT * FROM $tabelabd $where ORDER BY id ASC");

    foreach ($parametros as $campo => $dado) {
        $stmt->bindValue(":$campo", $dado['valor'], $dado['tipo']);
    }

    $stmt->execute();
    $notificacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$notificacoes) {
        echo json_encode([
            "success" => true,
            "total_registros" => 0,
            "Registros" => []
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // -------------------------------
    // 3. Função para buscar imagens
    // -------------------------------
    function buscarImagens(PDO $pdo, int $idNotificacao): array {
        $stmtImg = $pdo->prepare("SELECT id, nome_imagem FROM uploadimages WHERE id_notificacao = :id_notificacao");
        $stmtImg->bindValue(':id_notificacao', $idNotificacao, PDO::PARAM_INT);
        $stmtImg->execute();
        return $stmtImg->fetchAll(PDO::FETCH_ASSOC);
    }

    function buscarNomeCondominio(PDO $pdo, int $idCondominio): string {
        $stmtCond = $pdo->prepare("SELECT nome FROM condominios WHERE id = :id");
        $stmtCond->bindValue(':id', $idCondominio, PDO::PARAM_INT);
        $stmtCond->execute();
        $condominio = $stmtCond->fetch(PDO::FETCH_ASSOC);
        return $condominio['nome'] ?? 'Condomínio Desconhecido';
    }

    // Adiciona o nome do condomínio a cada notificação
    foreach ($notificacoes as &$notificacao) {
        $notificacao['nome_condominio'] = buscarNomeCondominio($pdo, (int)$notificacao['id_condominio']);
    }

    // Adiciona imagens a cada notificação
    foreach ($notificacoes as &$notificacao) {
        $notificacao['imagens'] = buscarImagens($pdo, (int)$notificacao['id']);
    }

    

    // -------------------------------
    // 4. Retorno final
    // -------------------------------
    echo json_encode([
        "success" => true,
        "total_registros" => count($notificacoes),
        "Registros" => $notificacoes,
        "filtros_aplicados" => array_keys($parametros)
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erro na consulta ao banco de dados",
        "error_details" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erro interno do servidor",
        "error_details" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
