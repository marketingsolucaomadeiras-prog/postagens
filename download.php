<?php
/**
 * Download seguro de imagem individual ou pacote ZIP com todas as imagens do post (Carrossel).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

requireAuth();
$pdo = getDB();

// Download de 1 imagem
if (!empty($_GET['image_id'])) {
    $imgId = (int) $_GET['image_id'];
    $stmt = $pdo->prepare('SELECT * FROM post_images WHERE id = ?');
    $stmt->execute([$imgId]);
    $img = $stmt->fetch();
    if (!$img) {
        http_response_code(404);
        exit('Imagem não encontrada.');
    }

    $absPath = realpath(BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $img['file_path']));
    $uploadsRoot = realpath(UPLOAD_PATH);
    if (!$absPath || !$uploadsRoot || strpos($absPath, $uploadsRoot) !== 0 || !is_file($absPath)) {
        http_response_code(404);
        exit('Arquivo não encontrado no servidor.');
    }

    $downloadName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) $img['original_name']);
    $mime = function_exists('mime_content_type') ? (mime_content_type($absPath) ?: 'application/octet-stream') : 'application/octet-stream';

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . filesize($absPath));
    readfile($absPath);
    exit;
}

// Download de todas as imagens de um post em ZIP (ideal para Carrossel)
if (!empty($_GET['post_id'])) {
    $postId = (int) $_GET['post_id'];
    $stmtPost = $pdo->prepare('SELECT title FROM posts WHERE id = ?');
    $stmtPost->execute([$postId]);
    $post = $stmtPost->fetch();
    if (!$post) {
        http_response_code(404);
        exit('Postagem não encontrada.');
    }

    $stmtImgs = $pdo->prepare('SELECT * FROM post_images WHERE post_id = ? ORDER BY sort_order ASC, id ASC');
    $stmtImgs->execute([$postId]);
    $images = $stmtImgs->fetchAll();
    if (empty($images)) {
        http_response_code(404);
        exit('Esta postagem não possui imagens.');
    }

    // Se houver apenas 1 imagem, faz download direto dela
    if (count($images) === 1) {
        header('Location: ' . BASE_URL . '/download.php?image_id=' . (int) $images[0]['id']);
        exit;
    }

    $uploadsRoot = realpath(UPLOAD_PATH);
    $filesToPack = [];
    foreach ($images as $idx => $img) {
        $abs = realpath(BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $img['file_path']));
        if ($abs && $uploadsRoot && strpos($abs, $uploadsRoot) === 0 && is_file($abs)) {
            $ext = pathinfo($abs, PATHINFO_EXTENSION) ?: 'png';
            $entryName = sprintf('slide_%02d_%s', $idx + 1, preg_replace('/[^a-zA-Z0-9._-]/', '_', $img['original_name']));
            if (strtolower(pathinfo($entryName, PATHINFO_EXTENSION)) !== strtolower($ext)) {
                $entryName .= '.' . $ext;
            }
            $filesToPack[] = ['path' => $abs, 'name' => $entryName];
        }
    }

    if (empty($filesToPack)) {
        http_response_code(404);
        exit('Arquivos de imagem não encontrados.');
    }

    $zipName = slugify($post['title']) . '_imagens.zip';

    if (class_exists('ZipArchive')) {
        $tmpZip = tempnam(sys_get_temp_dir(), 'pfzip_');
        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::OVERWRITE) === true) {
            foreach ($filesToPack as $f) {
                $zip->addFile($f['path'], $f['name']);
            }
            $zip->close();

            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $zipName . '"');
            header('Content-Length: ' . filesize($tmpZip));
            readfile($tmpZip);
            @unlink($tmpZip);
            exit;
        }
    }

    // Fallback: construtor ZIP STORE em PHP puro (funciona mesmo sem extensão php_zip!)
    $zipBinary = buildPurePhpZip($filesToPack);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $zipName . '"');
    header('Content-Length: ' . strlen($zipBinary));
    echo $zipBinary;
    exit;
}

http_response_code(400);
exit('Parâmetros inválidos.');

/**
 * Gera um arquivo ZIP padrão (método STORE) sem depender de extensões externas.
 */
function buildPurePhpZip(array $files): string
{
    $data = '';
    $centralDir = '';
    $offset = 0;

    foreach ($files as $file) {
        $content = file_get_contents($file['path']);
        if ($content === false) {
            continue;
        }
        $name = $file['name'];
        $crc = crc32($content);
        $len = strlen($content);

        // Local file header
        $localHeader = pack(
            'VvvvvvVVVvv',
            0x04034b50,
            20,
            0,
            0, // STORE
            0,
            0,
            $crc,
            $len,
            $len,
            strlen($name),
            0
        );
        $data .= $localHeader . $name . $content;

        // Central directory header
        $centralDir .= pack(
            'VvvvvvvVVVvvvvvVV',
            0x02014b50,
            20,
            20,
            0,
            0,
            0,
            0,
            $crc,
            $len,
            $len,
            strlen($name),
            0,
            0,
            0,
            0,
            0,
            $offset
        ) . $name;

        $offset = strlen($data);
    }

    $count = count($files);
    $endOfCentral = pack(
        'VvvvvVVv',
        0x06054b50,
        0,
        0,
        $count,
        $count,
        strlen($centralDir),
        strlen($data),
        0
    );

    return $data . $centralDir . $endOfCentral;
}
