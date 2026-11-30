<?php

function productPhotoPath(int $id): string
{
    $directory = getenv('MINIMARKET_PHOTO_DIR') ?: dirname(__DIR__, 3) . '/minimarket_fotos';
    return $directory . '/' . $id . '.img';
}

function productPhotoUrl(array $product, bool $catalog = false): ?string
{
    $id = (int) $product['id_producto'];
    if (is_file(productPhotoPath($id))) {
        return 'foto_producto.php?id=' . $id . ($catalog ? '&catalogo=1' : '');
    }

    $barcode = $product['codigo_barra'] ?? '';
    if (!preg_match('/^[0-9]{13}$/D', $barcode)) return null;

    $reference = 'assets/img/productos/' . $barcode . '.webp';
    return is_file(dirname(__DIR__) . '/' . $reference) ? $reference : null;
}

function productImageInfo(string $bytes): ?array
{
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return null;
    }
    return $info;
}

function saveProductPhoto(int $id, array $upload): void
{
    $tmp = $upload['tmp_name'] ?? '';
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
        throw new DomainException('Selecciona una foto JPG, PNG o WebP de hasta 2 MB.');
    }
    $size = filesize($tmp);
    $bytes = $size && $size <= 2 * 1024 * 1024 ? file_get_contents($tmp) : false;
    $info = $bytes === false ? null : productImageInfo($bytes);
    if (!$info || max($info[0], $info[1]) > 6000) {
        throw new DomainException('Usa una foto JPG, PNG o WebP de hasta 2 MB y 6000 píxeles por lado.');
    }

    $target = productPhotoPath($id);
    $directory = dirname($target);
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new DomainException('No se pudo crear la carpeta de fotos. Revisa los permisos de Apache.');
    }
    $stage = $directory . '/' . bin2hex(random_bytes(16)) . '.tmp';
    if (!@move_uploaded_file($tmp, $stage) || !@rename($stage, $target)) {
        if (is_file($stage)) @unlink($stage);
        throw new DomainException('No se pudo guardar la foto. Revisa los permisos de la carpeta de fotos.');
    }
}
