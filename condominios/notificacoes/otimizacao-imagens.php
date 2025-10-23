<?php
// Funções para otimização de imagens

/**
 * Redimensiona e otimiza uma imagem
 */
function otimizarImagem($origem, $destino, $maxWidth = 1200, $maxHeight = 1200, $qualidade = 85) {
    // Verifica se a extensão GD está carregada
    if (!extension_loaded('gd')) {
        return false;
    }

    // Obtém informações da imagem
    $info = getimagesize($origem);
    if (!$info) {
        return false;
    }

    list($larguraOriginal, $alturaOriginal, $tipo) = $info;

    // Cria a imagem a partir do arquivo original
    switch ($tipo) {
        case IMAGETYPE_JPEG:
            $imagemOriginal = imagecreatefromjpeg($origem);
            break;
        case IMAGETYPE_PNG:
            $imagemOriginal = imagecreatefrompng($origem);
            break;
        case IMAGETYPE_GIF:
            $imagemOriginal = imagecreatefromgif($origem);
            break;
        case IMAGETYPE_WEBP:
            $imagemOriginal = imagecreatefromwebp($origem);
            break;
        default:
            return false;
    }

    if (!$imagemOriginal) {
        return false;
    }

    // Calcula as novas dimensões mantendo a proporção
    $novasDimensoes = calcularNovasDimensoes($larguraOriginal, $alturaOriginal, $maxWidth, $maxHeight);
    $novaLargura = $novasDimensoes['largura'];
    $novaAltura = $novasDimensoes['altura'];

    // Cria a nova imagem redimensionada
    $imagemNova = imagecreatetruecolor($novaLargura, $novaAltura);

    // Para PNG e GIF, preserva a transparência
    if ($tipo == IMAGETYPE_PNG || $tipo == IMAGETYPE_GIF) {
        imagealphablending($imagemNova, false);
        imagesavealpha($imagemNova, true);
        $transparente = imagecolorallocatealpha($imagemNova, 0, 0, 0, 127);
        imagefill($imagemNova, 0, 0, $transparente);
    }

    // Redimensiona a imagem
    imagecopyresampled(
        $imagemNova, $imagemOriginal,
        0, 0, 0, 0,
        $novaLargura, $novaAltura,
        $larguraOriginal, $alturaOriginal
    );

    // Salva a imagem otimizada
    $resultado = false;
    switch ($tipo) {
        case IMAGETYPE_JPEG:
            $resultado = imagejpeg($imagemNova, $destino, $qualidade);
            break;
        case IMAGETYPE_PNG:
            // PNG usa compressão de 0-9 (inverso da qualidade JPEG)
            $compressaoPng = round((100 - $qualidade) / 10);
            $resultado = imagepng($imagemNova, $destino, $compressaoPng);
            break;
        case IMAGETYPE_GIF:
            $resultado = imagegif($imagemNova, $destino);
            break;
        case IMAGETYPE_WEBP:
            $resultado = imagewebp($imagemNova, $destino, $qualidade);
            break;
    }

    // Libera a memória
    imagedestroy($imagemOriginal);
    imagedestroy($imagemNova);

    return $resultado;
}

/**
 * Calcula as novas dimensões mantendo a proporção
 */
function calcularNovasDimensoes($larguraOriginal, $alturaOriginal, $maxWidth, $maxHeight) {
    $ratio = min($maxWidth / $larguraOriginal, $maxHeight / $alturaOriginal);
    
    // Se a imagem já é menor que o máximo, mantém o tamanho original
    if ($ratio >= 1) {
        return [
            'largura' => $larguraOriginal,
            'altura' => $alturaOriginal
        ];
    }

    return [
        'largura' => round($larguraOriginal * $ratio),
        'altura' => round($alturaOriginal * $ratio)
    ];
}

/**
 * Converte imagem para WebP (formato mais leve)
 */
function converterParaWebP($origem, $destino, $qualidade = 85) {
    if (!function_exists('imagewebp')) {
        return false;
    }

    $info = getimagesize($origem);
    if (!$info) {
        return false;
    }

    list($largura, $altura, $tipo) = $info;

    switch ($tipo) {
        case IMAGETYPE_JPEG:
            $imagem = imagecreatefromjpeg($origem);
            break;
        case IMAGETYPE_PNG:
            $imagem = imagecreatefrompng($origem);
            break;
        case IMAGETYPE_GIF:
            $imagem = imagecreatefromgif($origem);
            break;
        default:
            return false;
    }

    if (!$imagem) {
        return false;
    }

    $resultado = imagewebp($imagem, $destino, $qualidade);
    imagedestroy($imagem);

    return $resultado;
}

/**
 * Otimiza uma imagem com todas as estratégias
 */
function processarImagemCompleta($arquivoOriginal, $destino, $opcoes = []) {
    $configuracao = array_merge([
        'max_width' => 1200,
        'max_height' => 1200,
        'qualidade' => 85,
        'converter_webp' => true,
        'manter_original' => false
    ], $opcoes);

    // Primeiro redimensiona e otimiza
    $sucesso = otimizarImagem(
        $arquivoOriginal,
        $destino,
        $configuracao['max_width'],
        $configuracao['max_height'],
        $configuracao['qualidade']
    );

    if (!$sucesso) {
        return false;
    }

    // Se solicitado, converte para WebP
    if ($configuracao['converter_webp']) {
        $destinoWebP = preg_replace('/\.[^.]+$/', '.webp', $destino);
        $sucessoWebP = converterParaWebP($destino, $destinoWebP, $configuracao['qualidade']);
        
        if ($sucessoWebP) {
            // Se conseguiu converter para WebP e não quer manter o original
            if (!$configuracao['manter_original']) {
                unlink($destino);
                return $destinoWebP; // Retorna o nome do arquivo WebP
            }
        }
    }

    return $destino;
}

/**
 * Valida se o arquivo é uma imagem válida
 */
function validarImagem($arquivo, $tamanhoMaxMB = 10) {
    // Verifica o tamanho do arquivo
    if (filesize($arquivo) > $tamanhoMaxMB * 1024 * 1024) {
        return ['valido' => false, 'erro' => 'Arquivo muito grande'];
    }

    // Verifica se é uma imagem válida
    $info = getimagesize($arquivo);
    if (!$info) {
        return ['valido' => false, 'erro' => 'Arquivo não é uma imagem válida'];
    }

    $tiposPermitidos = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
    if (!in_array($info[2], $tiposPermitidos)) {
        return ['valido' => false, 'erro' => 'Tipo de imagem não suportado'];
    }

    return ['valido' => true, 'info' => $info];
}
?>