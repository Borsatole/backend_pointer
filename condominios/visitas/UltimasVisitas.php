<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/middlewares/Autenticacao.php';
require_once dirname(__DIR__, 2) . '/middlewares/lentidao-teste-api.php';
require_once dirname(__DIR__, 2) . '/conexao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Método não permitido"]);
    exit();
}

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

            switch ($campo) {
                case 'id_condominio':
                    if (!is_numeric($valor)) {
                        http_response_code(400);
                        echo json_encode([
                            "success" => false,
                            "message" => "Campo $campo deve ser numérico"
                        ]);
                        exit();
                    }
                    $filtros[] = "v.id_condominio = :id_condominio";
                    $parametros['id_condominio'] = ['valor' => (int)$valor, 'tipo' => PDO::PARAM_INT];
                    break;

                case 'data_minima':
                    $filtros[] = "v.entrada >= :data_minima";
                    $parametros['data_minima'] = ['valor' => $valor . ' 00:00:00', 'tipo' => PDO::PARAM_STR];
                    break;

                case 'data_maxima':
                    $filtros[] = "v.entrada <= :data_maxima";
                    $parametros['data_maxima'] = ['valor' => $valor . ' 23:59:59', 'tipo' => PDO::PARAM_STR];
                    break;
            }
        }
    }

    $where = $filtros ? "WHERE " . implode(" AND ", $filtros) : "";

    // -------------------------------
    // 2. Definir limite de registros
    // -------------------------------
    $limite = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 30;

    // -------------------------------
    // 3. Buscar últimas visitas
    // -------------------------------
    $sql = "
        SELECT 
            v.*, 
            c.nome AS nome_condominio
        FROM visitas v
        LEFT JOIN condominios c ON v.id_condominio = c.id
        $where
        ORDER BY v.entrada DESC
        LIMIT :limit
    ";

    $stmt = $pdo->prepare($sql);

    // bind dos filtros
    foreach ($parametros as $campo => $dado) {
        $stmt->bindValue(":$campo", $dado['valor'], $dado['tipo']);
    }

    // bind do limite
    $stmt->bindValue(":limit", $limite, PDO::PARAM_INT);

    $stmt->execute();
    $visitas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // -------------------------------
    // 4. Retorno final
    // -------------------------------
    echo json_encode([
        "success" => true,
        "total_registros" => count($visitas),
        "Registros" => $visitas,
        "filtros_aplicados" => array_keys($parametros),
        "limite_aplicado" => $limite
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
