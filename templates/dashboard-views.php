<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($view)) {
    exit;
}
$query = array_intersect_key($_GET, array_flip(['period','series','year','season','start','end']));
$query['range'] = $ranges;
if (isset($_GET['uptime_year'])) {
    $query['uptime_year'] = (string) $uptimeYear;
}
if (isset($_GET['curves'])) {
    $query['curves'] = array_keys($curves);
}
if (isset($_GET['sensor'])) {
    $query['sensor'] = $sensor;
}
?>
<nav class="view-tabs" aria-label="Dashboard-Ansichten">
    <?php foreach ($views as $slug => $item) {
        $tabQuery = ['view'=>$slug] + $query;
        if ($slug !== $viewKey) {
            unset($tabQuery['curves'], $tabQuery['sensor']);
        }
        ?>
        <a href="./?<?= escapeAccount(http_build_query($tabQuery)) ?>"<?= $viewKey === $slug ? ' aria-current="page"' : '' ?>><?= escapeAccount($item['title']) ?></a>
    <?php } ?>
</nav>
