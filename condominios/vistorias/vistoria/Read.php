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

$tabelabd = 'vistorias';
global $pdo;

try {
    // -------------------------------
    // 1. Definição de filtros
    // -------------------------------
    $filtrosPermitidos = [
        'id' => 'exato',
        'id_condominio' => 'exato',
    ];

    $filtros = [];
    $parametros = [];

    // -------------------------------
    // 2. Configuração de JOINs dinâmicos
    // -------------------------------
    $joins = [
        'condominios' => [
            'tipo' => 'LEFT JOIN',
            'condicao' => 'vistorias.id_condominio = condominios.id',
            'campos' => 'condominios.nome AS nome_condominio'
        ],
        // Adicione mais joins aqui conforme necessário:
        // 'usuarios' => [
        //     'tipo' => 'LEFT JOIN',
        //     'condicao' => 'vistorias.responsavel = usuarios.id',
        //     'campos' => 'usuarios.nome AS nome_usuario'
        // ]
    ];

    // Montar parte SELECT com campos adicionais dos JOINs
    $camposAdicionais = '';
    foreach ($joins as $tabela => $config) {
        if (!empty($config['campos'])) {
            $camposAdicionais .= ', ' . $config['campos'];
        }
    }

    // Montar parte JOIN da query
    $joinSQL = '';
    foreach ($joins as $tabela => $config) {
        $tipo = $config['tipo'] ?? 'LEFT JOIN';
        $condicao = $config['condicao'];
        $joinSQL .= " $tipo $tabela ON $condicao";
    }

    // -------------------------------
    // 3. Processar filtros
    // -------------------------------
    foreach ($filtrosPermitidos as $campo => $tipoBusca) {
        if (!empty($_GET[$campo])) {
            $valor = trim($_GET[$campo]);

            // Adicionar prefixo da tabela principal para evitar ambiguidade
            $campoCompleto = (strpos($campo, '.') === false) 
                ? "$tabelabd.$campo" 
                : $campo;

            if ($tipoBusca === 'exato' && is_numeric($valor)) {
                $filtros[] = "$campoCompleto = :$campo";
                $parametros[$campo] = ['valor' => (int) $valor, 'tipo' => PDO::PARAM_INT];
            } elseif ($tipoBusca === 'exato') {
                $filtros[] = "$campoCompleto = :$campo";
                $parametros[$campo] = ['valor' => $valor, 'tipo' => PDO::PARAM_STR];
            } elseif ($tipoBusca === 'like') {
                $filtros[] = "$campoCompleto LIKE :$campo";
                $parametros[$campo] = ['valor' => "%$valor%", 'tipo' => PDO::PARAM_STR];
            }
        }
    }

    $where = $filtros ? "WHERE " . implode(" AND ", $filtros) : "";

    // -------------------------------
    // 4. Query final com JOINs
    // -------------------------------
    $sqlRegistros = "SELECT $tabelabd.*$camposAdicionais 
                     FROM $tabelabd 
                     $joinSQL 
                     $where 
                     ORDER BY $tabelabd.id DESC";

    $stmtRegistros = $pdo->prepare($sqlRegistros);

    foreach ($parametros as $campo => $dado) {
        $stmtRegistros->bindValue(":$campo", $dado['valor'], $dado['tipo']);
    }

    $stmtRegistros->execute();
    $Registros = $stmtRegistros->fetchAll(PDO::FETCH_ASSOC);

    // -------------------------------
    // 5. Retorno final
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