<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/middlewares/Autenticacao.php';
require_once dirname(__DIR__, 2) . '/middlewares/lentidao-teste-api.php';
require_once dirname(__DIR__, 2) . '/conexao.php';


// Inclui as funções de otimização se existirem
$otimizacaoFile = __DIR__ . '/otimizacao-imagens.php';
$usarOtimizacao = file_exists($otimizacaoFile);
if ($usarOtimizacao) {
    require_once $otimizacaoFile;
}

$uploadDir = __DIR__ . "/uploads/";

// Verifica método
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Método não permitido"]);
    exit();
}



// Recebe dados
$id = intval($_POST['id'] ?? 0);
$titulo = $_POST['titulo'] ?? '';
$mensagem = $_POST['mensagem'] ?? '';
$lida = isset($_POST['lida']) ? (bool)$_POST['lida'] : null;
$imagensExistentes = $_POST['imagens_existentes'] ?? [];
$imagensNovas = $_FILES['imagens'] ?? null;

// Validação
if (!$id) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "ID não informado"]);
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

    // Atualiza campos principais
    $setters = [];
    $params = [':id' => $id];

    if ($titulo !== '') {
        $setters[] = "titulo = :titulo";
        $params[':titulo'] = $titulo;
    }
    
    if ($mensagem !== '') {
        $setters[] = "mensagem = :mensagem";
        $params[':mensagem'] = $mensagem;
    }
    
    if ($lida !== null) {
        $setters[] = "lida = :lida";
        $params[':lida'] = $lida ? 1 : 0;
    }

    $setters[] = "data_atualizacao = CURRENT_TIMESTAMP";

    $sql = "UPDATE notificacoes SET " . implode(", ", $setters) . " WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // Gerencia imagens existentes
    if (!empty($imagensExistentes)) {
        // Se há imagens existentes, remove apenas as que não estão na lista
        $placeholders = str_repeat('?,', count($imagensExistentes) - 1) . '?';
        $stmtDel = $pdo->prepare("DELETE FROM uploadimages WHERE id_notificacao = ? AND nome_imagem NOT IN ($placeholders)");
        $stmtDel->execute(array_merge([$id], $imagensExistentes));
        
        // Remove arquivos físicos que não estão mais na lista
        $stmtSelect = $pdo->prepare("SELECT nome_imagem FROM uploadimages WHERE id_notificacao = ?");
        $stmtSelect->execute([$id]);
        $imagensAtuais = $stmtSelect->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($imagensAtuais as $imagem) {
            if (!in_array($imagem, $imagensExistentes)) {
                $arquivoParaRemover = $uploadDir . $imagem;
                if (file_exists($arquivoParaRemover)) {
                    unlink($arquivoParaRemover);
                }
            }
        }
    } else {
        // Se não há imagens existentes, remove todas as imagens
        $stmtSelect = $pdo->prepare("SELECT nome_imagem FROM uploadimages WHERE id_notificacao = ?");
        $stmtSelect->execute([$id]);
        $imagensParaRemover = $stmtSelect->fetchAll(PDO::FETCH_COLUMN);
        
        // Remove arquivos físicos
        foreach ($imagensParaRemover as $imagem) {
            $arquivoParaRemover = $uploadDir . $imagem;
            if (file_exists($arquivoParaRemover)) {
                unlink($arquivoParaRemover);
            }
        }
        
        // Remove registros do banco
        $stmtDelAll = $pdo->prepare("DELETE FROM uploadimages WHERE id_notificacao = ?");
        $stmtDelAll->execute([$id]);
    }

    // Processa novas imagens
    if ($imagensNovas && is_array($imagensNovas['name'])) {
        $stmtImg = $pdo->prepare("INSERT INTO uploadimages (id_notificacao, nome_imagem) VALUES (?, ?)");

        foreach ($imagensNovas['name'] as $index => $name) {
            if ($imagensNovas['error'][$index] !== UPLOAD_ERR_OK) {
                $errosImagens[] = "Erro no upload de: $name";
                continue;
            }

            $tmp = $imagensNovas['tmp_name'][$index];
            $tamanhoOriginal = $imagensNovas['size'][$index];

            // Se a otimização está disponível, usa ela
            if ($usarOtimizacao) {
                // Valida a imagem
                $validacao = validarImagem($tmp, 10); // Max 10MB
                if (!$validacao['valido']) {
                    $errosImagens[] = "$name: " . $validacao['erro'];
                    continue;
                }

                $ext = pathinfo($name, PATHINFO_EXTENSION);
                $nomeBase = time() . "_" . md5($name . $index);
                
                // Configurações de otimização
                $opcoes = [
                    'max_width' => 1200,
                    'max_height' => 1200,
                    'qualidade' => 85,
                    'converter_webp' => true,
                    'manter_original' => false
                ];

                $destino = $uploadDir . $nomeBase . "." . $ext;
                
                // Processa e otimiza a imagem
                $arquivoFinal = processarImagemCompleta($tmp, $destino, $opcoes);
                
                if ($arquivoFinal) {
                    $nomeArquivoFinal = basename($arquivoFinal);
                    $tamanhoOtimizado = filesize($arquivoFinal);
                    
                    $imagensSalvas[] = [
                        'nome' => $nomeArquivoFinal,
                        'tamanho_original' => $tamanhoOriginal,
                        'tamanho_otimizado' => $tamanhoOtimizado,
                        'reducao_percentual' => round((($tamanhoOriginal - $tamanhoOtimizado) / $tamanhoOriginal) * 100, 2)
                    ];

                    // Insere no banco
                    $stmtImg->execute([$id, $nomeArquivoFinal]);
                } else {
                    $errosImagens[] = "Erro ao processar: $name";
                }
            } else {
                // Processamento simples sem otimização
                $ext = pathinfo($name, PATHINFO_EXTENSION);
                $novoNome = time() . "_" . md5($name . $index) . "." . $ext;
                $destino = $uploadDir . $novoNome;

                if (move_uploaded_file($tmp, $destino)) {
                    $imagensSalvas[] = $novoNome;

                    // Insere no banco
                    $stmtImg->execute([$id, $novoNome]);
                } else {
                    $errosImagens[] = "Erro ao fazer upload de: $name";
                }
            }
        }
    }

    $resposta = [
        "success" => true,
        "message" => "Registro atualizado com sucesso",
        "imagens_salvas" => $imagensSalvas
    ];

    if (!empty($errosImagens)) {
        $resposta['avisos'] = $errosImagens;
    }

    if ($usarOtimizacao) {
        $resposta['otimizacao_ativa'] = true;
    }

    http_response_code(200);
    echo json_encode($resposta);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erro ao atualizar registro",
        "error" => $e->getMessage()
    ]);
}
?>