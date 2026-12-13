<?php if (!empty($learnerWorkResources)): ?>
    <section class="dash-panel learner-work-resources" aria-labelledby="learner-work-resources-title">
        <div class="panel-heading"><div><p class="eyebrow">LEARNING MATERIALS</p><h2 id="learner-work-resources-title">Videos, links, and files</h2></div><span class="panel-count"><?= count($learnerWorkResources) ?> resource<?= count($learnerWorkResources) === 1 ? '' : 's' ?></span></div>
        <div class="learner-work-resource-list">
            <?php foreach ($learnerWorkResources as $learnerResource):
                $resourceTitle = (string)$learnerResource['title'];
                $isUploadedVideo = (string)$learnerResource['resource_type'] === 'video';
                $isUploadedFile = (string)$learnerResource['resource_type'] === 'file';
                $resourceUrl = ($isUploadedVideo || $isUploadedFile)
                    ? tab_url('teacher_work_video.php?resource=' . (int)$learnerResource['id'])
                    : (string)($learnerResource['resource_url'] ?? '');
                $fileExtension = $isUploadedFile ? strtolower(pathinfo((string)($learnerResource['original_filename'] ?? ''), PATHINFO_EXTENSION)) : '';
                if ($isUploadedVideo) {
                    $uploadedExtension = strtolower(pathinfo((string)($learnerResource['original_filename'] ?? ''), PATHINFO_EXTENSION));
                    $resourcePlayer = in_array($uploadedExtension, ['mp4', 'webm'], true) ? ['kind' => $uploadedExtension, 'src' => $resourceUrl] : ['kind' => 'link', 'src' => $resourceUrl];
                } else {
                    $resourcePlayer = $resourceUrl !== '' ? teacher_work_resource_player($resourceUrl) : ['kind' => 'link', 'src' => ''];
                }
            ?>
                <article class="learner-work-resource-card">
                    <h3><?= e($resourceTitle) ?></h3>
                    <?php if (in_array($resourcePlayer['kind'], ['mp4', 'webm'], true)): ?>
                        <video controls playsinline preload="metadata" aria-label="<?= e($resourceTitle) ?>" data-learner-resource-open>
                            <source src="<?= e($resourcePlayer['src']) ?>" type="<?= $resourcePlayer['kind'] === 'webm' ? 'video/webm' : 'video/mp4' ?>">
                            Your browser cannot play this video. <a href="<?= e($resourceUrl) ?>" target="_blank" rel="noopener noreferrer">Open the video</a>.
                        </video>
                    <?php elseif ($isUploadedFile && in_array($fileExtension, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)): ?>
                        <a class="learner-work-resource-image-link" href="<?= e($resourceUrl) ?>" target="_blank" rel="noopener noreferrer" data-learner-resource-open><img class="learner-work-resource-image" src="<?= e($resourceUrl) ?>" alt="<?= e($resourceTitle) ?>" loading="lazy"></a>
                        <a class="learner-work-resource-open" href="<?= e($resourceUrl) ?>" target="_blank" rel="noopener noreferrer" data-learner-resource-open>Open image <span aria-hidden="true">&#8599;</span></a>
                    <?php elseif ($isUploadedFile && $fileExtension === 'pdf'): ?>
                        <div class="learner-work-resource-pdf"><iframe src="<?= e($resourceUrl) ?>" title="<?= e($resourceTitle) ?>" loading="lazy" data-learner-resource-open></iframe></div>
                        <a class="learner-work-resource-open" href="<?= e($resourceUrl) ?>" target="_blank" rel="noopener noreferrer" data-learner-resource-open>Open or download PDF <span aria-hidden="true">&#8599;</span></a>
                    <?php elseif ($isUploadedFile): ?>
                        <p class="learner-work-resource-file-meta"><?= e(strtoupper($fileExtension)) ?> file · <?= e(number_format((int)($learnerResource['file_size'] ?? 0) / 1048576, 1)) ?> MB</p>
                        <a class="learner-work-resource-download" href="<?= e($resourceUrl) ?>" data-learner-resource-open>Download <?= e((string)($learnerResource['original_filename'] ?? $resourceTitle)) ?></a>
                    <?php elseif (in_array($resourcePlayer['kind'], ['youtube', 'vimeo'], true)): ?>
                        <div class="learner-work-resource-embed"><iframe src="<?= e($resourcePlayer['src']) ?>" title="<?= e($resourceTitle) ?>" loading="lazy" allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen data-learner-resource-open></iframe></div>
                        <a class="learner-work-resource-open" href="<?= e($resourceUrl) ?>" target="_blank" rel="noopener noreferrer" data-learner-resource-open>Open video in a new tab</a>
                    <?php else: ?>
                        <a class="learner-work-resource-open" href="<?= e($resourceUrl) ?>" target="_blank" rel="noopener noreferrer" data-learner-resource-open><?= e($resourceUrl) ?> <span aria-hidden="true">&#8599;</span></a>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
