<?php
declare(strict_types=1);

function save_profile_photo(PDO $pdo, array &$user): string
{
    $role = (string)($user['role'] ?? '');
    if (!in_array($role, ['learner', 'teacher', 'school_head', 'subject_coordinator'], true)) {
        throw new DomainException('This account cannot update a profile photo.');
    }

    $file = $_FILES['profile_photo'] ?? null;
    if (!is_array($file)) throw new DomainException('Choose a profile photo to upload.');
    $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new DomainException('The photo is larger than this server accepts. Choose an image under 5 MB.');
    }
    if ($uploadError !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
        throw new DomainException('Choose a JPG, PNG, or WebP photo to upload.');
    }
    if ((int)($file['size'] ?? 0) < 1 || (int)$file['size'] > 5 * 1024 * 1024) {
        throw new DomainException('Choose an image smaller than 5 MB.');
    }

    $imageInfo = @getimagesize((string)$file['tmp_name']);
    $imageTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mimeType = is_array($imageInfo) ? (string)($imageInfo['mime'] ?? '') : '';
    if (!isset($imageTypes[$mimeType]) || (int)($imageInfo[0] ?? 0) < 1 || (int)($imageInfo[1] ?? 0) < 1 || (int)$imageInfo[0] > 6000 || (int)$imageInfo[1] > 6000) {
        throw new DomainException('Use a JPG, PNG, or WebP image no larger than 6000 by 6000 pixels.');
    }

    $fullName = (string)($user['full_name'] ?? 'learner');
    $nameForFolder = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $fullName) : $fullName;
    $folderSlug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $nameForFolder !== false ? $nameForFolder : $fullName), '-'));
    if ($folderSlug === '') $folderSlug = $role === 'school_head' ? 'school-head' : $role;
    $profileDirectory = dirname(__DIR__) . '/uploads/profile_photos/' . (int)$user['id'] . '-' . $folderSlug;
    if (!is_dir($profileDirectory) && !mkdir($profileDirectory, 0755, true) && !is_dir($profileDirectory)) {
        throw new RuntimeException('Could not create the profile photo folder.');
    }

    $relativePhotoPath = 'uploads/profile_photos/' . (int)$user['id'] . '-' . $folderSlug . '/profile-' . bin2hex(random_bytes(8)) . '.' . $imageTypes[$mimeType];
    $absolutePhotoPath = dirname(__DIR__) . '/' . $relativePhotoPath;
    if (!move_uploaded_file((string)$file['tmp_name'], $absolutePhotoPath)) {
        throw new RuntimeException('Could not save the uploaded profile photo.');
    }

    try {
        $savePhoto = $pdo->prepare('UPDATE users SET profile_photo = ? WHERE id = ? AND role = ?');
        $savePhoto->execute([$relativePhotoPath, $user['id'], $role]);
        if ($savePhoto->rowCount() !== 1) throw new RuntimeException('The profile photo could not be linked to this account.');
    } catch (Throwable $e) {
        @unlink($absolutePhotoPath);
        throw $e;
    }

    $oldPhotoPath = (string)($user['profile_photo'] ?? '');
    $ownedPhotoPattern = '~\Auploads/profile_photos/' . (int)$user['id'] . '-[a-z0-9-]+/profile-[a-f0-9]{16}\.(?:jpg|png|webp)\z~i';
    if ($oldPhotoPath !== '' && $oldPhotoPath !== $relativePhotoPath && preg_match($ownedPhotoPattern, $oldPhotoPath)) {
        $oldAbsolutePhotoPath = dirname(__DIR__) . '/' . $oldPhotoPath;
        if (is_file($oldAbsolutePhotoPath)) @unlink($oldAbsolutePhotoPath);
    }

    $user['profile_photo'] = $relativePhotoPath;
    set_current_user($user);
    return 'Your profile photo was saved.';
}
