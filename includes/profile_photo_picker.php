<form class="profile-photo-form sidebar-profile-photo-form" method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="upload_profile_photo">
    <input class="profile-photo-input" type="file" name="profile_photo" id="profile-photo-<?= e($role) ?>" accept="image/jpeg,image/png,image/webp" required data-profile-photo-input aria-label="Choose a profile photo">
    <button class="profile-photo-picker" type="button" data-open-profile-photo-modal aria-haspopup="dialog" aria-label="Edit profile photo" title="Edit profile photo">
        <?php if ($hasProfilePhoto): ?>
            <img src="<?= e($profilePhotoPath . '?v=' . filemtime($profilePhotoFile)) ?>" alt="<?= e($user['full_name']) ?> profile photo">
        <?php else: ?>
            <span class="profile-avatar"><?= e(initials($user['full_name'])) ?></span>
        <?php endif; ?>
        <span class="profile-photo-camera" aria-hidden="true">+</span>
    </button>
    <dialog class="profile-photo-dialog" data-profile-photo-dialog aria-labelledby="profile-photo-dialog-title-<?= e($role) ?>">
        <div class="profile-photo-dialog-panel">
            <div class="profile-photo-dialog-header">
                <div><p class="eyebrow">PROFILE PHOTO</p><h2 id="profile-photo-dialog-title-<?= e($role) ?>">Crop your photo</h2></div>
                <button type="button" class="profile-photo-close" data-close-profile-photo-modal aria-label="Close photo editor">×</button>
            </div>
            <p class="profile-photo-dialog-copy">Choose a photo, then drag to position it and adjust the crop.</p>
            <div class="profile-photo-crop-stage" data-profile-photo-crop-stage>
                <img data-profile-photo-crop-image alt="" hidden>
                <span data-profile-photo-crop-placeholder>Choose an image to begin</span>
            </div>
            <button type="button" class="profile-photo-file-button" data-select-profile-photo>Choose photo</button>
            <label class="profile-photo-zoom-control"><span>Zoom</span><input data-profile-photo-zoom type="range" min="1" max="3" step="0.01" value="1" disabled></label>
            <p class="profile-photo-error" data-profile-photo-error role="alert" hidden></p>
            <div class="profile-photo-dialog-actions">
                <button type="button" class="button button-quiet" data-close-profile-photo-modal>Cancel</button>
                <button type="button" class="button button-primary" data-save-cropped-photo disabled>Save photo</button>
            </div>
        </div>
    </dialog>
</form>
