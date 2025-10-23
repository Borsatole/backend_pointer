<?php
require_once dirname(__DIR__, 3) . '/vendor/autoload.php';
require_once dirname(__DIR__, 3) . '/middlewares/Autenticacao.php';
require_once dirname(__DIR__, 3) . '/middlewares/lentidao-teste-api.php';
require_once dirname(__DIR__, 3) . '/conexao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Método não permitido"]);
    exit();
}

$tabelabd = 'vistoria_itens_condominio';

global $pdo;


try {
    // -------------------------------
    // 1. Definição de filtros
    // -------------------------------
    $filtrosPermitidos = [
        'id' => 'exato',
        'id_condominio' => 'exato',
        'nome_item' => 'like'
    ];

    $filtros = [];
    $parametros = [];

    foreach ($filtrosPermitidos as $campo => $tipoBusca) {
        if (!empty($_GET[$campo])) {
            $valor = trim($_GET[$campo]);

            // 🔢 Se o valor for numérico e o campo é exato, trata como INT
            if ($tipoBusca === 'exato' && is_numeric($valor)) {
                $filtros[] = "$campo = :$campo";
                $parametros[$campo] = ['valor' => (int) $valor, 'tipo' => PDO::PARAM_INT];
            }
            // 🔍 Busca exata com string
            elseif ($tipoBusca === 'exato') {
                $filtros[] = "$campo = :$campo";
                $parametros[$campo] = ['valor' => $valor, 'tipo' => PDO::PARAM_STR];
            }
            // 🔎 Busca aproximada
            elseif ($tipoBusca === 'like') {
                $filtros[] = "$campo LIKE :$campo";
                $parametros[$campo] = ['valor' => "%$valor%", 'tipo' => PDO::PARAM_STR];
            }
        }
    }


    $where = $filtros ? "WHERE " . implode(" AND ", $filtros) : "";

    // -------------------------------
    // 2. Buscar tudo
    // -------------------------------
    $sqlRegistros = "SELECT * FROM $tabelabd $where ORDER BY id DESC";
    $stmtRegistros = $pdo->prepare($sqlRegistros);

    foreach ($parametros as $campo => $dado) {
        $stmtRegistros->bindValue(":$campo", $dado['valor'], $dado['tipo']);
    }


    $stmtRegistros->execute();
    $Registros = $stmtRegistros->fetchAll(PDO::FETCH_ASSOC);


    // -------------------------------
    // 3. Retorno final
    // -------------------------------
    echo json_encode([
        "success" => true,
        "total_registros" => count($Registros),
        "Registros" => $Registros,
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
