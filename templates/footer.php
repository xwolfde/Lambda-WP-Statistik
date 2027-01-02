<?php

declare(strict_types=1);

use Xwolf\Lambda\SitePages;

if (!isset($config)) {
    exit;
}
?>
<footer>
    <span><?= !empty($signedIn) ? \Xwolf\Lambda\HttpGuard::html($siteTitle ?? $config->title) . ' · ' : '' ?>Version <?= \Xwolf\Lambda\HttpGuard::html($config->version) ?></span>
    <nav aria-label="Informationen">
        <?php foreach (SitePages::TITLES as $key => $title) { ?>
            <a href="./?page=<?= $key ?>"<?= $slug === $key ? ' aria-current="page"' : '' ?>><?= $title ?></a>
        <?php } ?>
    </nav>
</footer>
