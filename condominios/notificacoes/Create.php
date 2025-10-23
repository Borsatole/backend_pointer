<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/middlewares/Autenticacao.php';
require_once dirname(__DIR__, 2) . '/middlewares/lentidao-teste-api.php';
require_once dirname(__DIR__, 2) . '/conexao.php';
require_once __DIR__ . '/otimizacao-imagens.php'; // Inclui as funções de otimização

$uploadDir = __DIR__ . "/uploads/";

// Verifica método
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Método não permitido"]);
    exit();
}

// Recebe dados
$id_condominio = intval($_POST['id_condominio'] ?? 0);
$titulo = $_POST['titulo'] ?? '';
$mensagem = $_POST['mensagem'] ?? '';
$imagens = $_FILES['imagens'] ?? null;

// Validação
if (!$id_condominio) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Campos obrigatórios faltando"]);
    exit();
}

// Cria pasta de uploads se não existir
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$imagensSalvas = [];
$errosImagens = [];

try {
    global $pdo;

    // Cria tabela notificacoes se não existir
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notificacoes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_condominio INT NOT NULL,
            titulo VARCHAR(255) NOT NULL,
            mensagem TEXT NOT NULL,
            lida BOOLEAN DEFAULT FALSE,
            data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP,
            data_atualizacao DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (id_condominio) REFERENCES condominios(id)
        )
    ");

    // Cria tabela uploadimages se não existir
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS uploadimages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_notificacao INT NOT NULL,
            nome_imagem VARCHAR(255) NOT NULL,
            tamanho_original INT,
            tamanho_otimizado INT,
            formato_original VARCHAR(10),
            formato_final VARCHAR(10),
            data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (id_notificacao) REFERENCES notificacoes(id)
        )
    ");

    // Insere notificação
    $stmt = $pdo->prepare("
        INSERT INTO notificacoes (id_condominio, titulo, mensagem)
        VALUES (:id_condominio, :titulo, :mensagem)
    ");
    $stmt->bindParam(':id_condominio', $id_condominio, PDO::PARAM_INT);
    $stmt->bindParam(':titulo', $titulo);
    $stmt->bindParam(':mensagem', $mensagem);
    $stmt->execute();

    $novoId = $pdo->lastInsertId();

    // Processa imagens
    if ($imagens && is_array($imagens['name'])) {
        $stmtImg = $pdo->prepare("
            INSERT INTO uploadimages (id_notificacao, nome_imagem, tamanho_original, tamanho_otimizado, formato_original, formato_final)
            VALUES (:id_notificacao, :nome_imagem, :tamanho_original, :tamanho_otimizado, :formato_original, :formato_final)
        ");

        foreach ($imagens['name'] as $index => $name) {
            if ($imagens['error'][$index] !== UPLOAD_ERR_OK) {
                $errosImagens[] = "Erro no upload de: $name";
                continue;
            }

            $tmp = $imagens['tmp_name'][$index];
            $tamanhoOriginal = $imagens['size'][$index];
            
            // Valida a imagem
            $validacao = validarImagem($tmp, 10); // Max 10MB
            if (!$validacao['valido']) {
                $errosImagens[] = "$name: " . $validacao['erro'];
                continue;
            }

            $formatoOriginal = image_type_to_extension($validacao['info'][2], false);
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $nomeBase = time() . "_" . md5($name . $index);
            
            // Configurações de otimização
            $opcoes = [
                'max_width' => 1200,      // Largura máxima
                'max_height' => 1200,     // Altura máxima  
                'qualidade' => 85,        // Qualidade (85% é um bom balance)
                'converter_webp' => true, // Converte para WebP (mais leve)
                'manter_original' => false // Remove o arquivo original após conversão
            ];

            $destino = $uploadDir . $nomeBase . "." . $ext;
            
            // Processa e otimiza a imagem
            $arquivoFinal = processarImagemCompleta($tmp, $destino, $opcoes);
            
            if ($arquivoFinal) {
                $nomeArquivoFinal = basename($arquivoFinal);
                $tamanhoOtimizado = filesize($arquivoFinal);
                $formatoFinal = pathinfo($arquivoFinal, PATHINFO_EXTENSION);
                
                $imagensSalvas[] = [
                    'nome' => $nomeArquivoFinal,
                    'tamanho_original' => $tamanhoOriginal,
                    'tamanho_otimizado' => $tamanhoOtimizado,
                    'reducao_percentual' => round((($tamanhoOriginal - $tamanhoOtimizado) / $tamanhoOriginal) * 100, 2)
                ];

                // Insere no banco
                $stmtImg->bindParam(':id_notificacao', $novoId, PDO::PARAM_INT);
                $stmtImg->bindParam(':nome_imagem', $nomeArquivoFinal);
                $stmtImg->bindParam(':tamanho_original', $tamanhoOriginal, PDO::PARAM_INT);
                $stmtImg->bindParam(':tamanho_otimizado', $tamanhoOtimizado, PDO::PARAM_INT);
                $stmtImg->bindParam(':formato_original', $formatoOriginal);
                $stmtImg->bindParam(':formato_final', $formatoFinal);
                $stmtImg->execute();
            } else {
                $errosImagens[] = "Erro ao processar: $name";
            }
        }
    }

    $resposta = [
        "success" => true,
        "message" => "Registro criado com sucesso",
        "novo_id" => $novoId,
        "imagens" => $imagensSalvas
    ];

    if (!empty($errosImagens)) {
        $resposta['avisos'] = $errosImagens;
    }

    http_response_code(200);
    echo json_encode($resposta);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erro ao criar o registro",
        "error" => $e->getMessage()
    ]);
}
?>