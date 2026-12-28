<?php
declare(strict_types=1);

use Chim\Managers\PluginManager\Api\PluginWebRequest;

/** @var PluginWebRequest $web */
$style = (string) file_get_contents(__DIR__ . '/../ingame/style.css');
$script = (string) file_get_contents(__DIR__ . '/../ingame/app.js');
$html = (string) file_get_contents(__DIR__ . '/../ingame/index.html');
$mainStart = strpos($html, '<main');
$mainEnd = strpos($html, '</main>');
$markup = ($mainStart !== false && $mainEnd !== false)
    ? substr($html, $mainStart, ($mainEnd + strlen('</main>')) - $mainStart)
    : '<p>Private Conversation UI unavailable.</p>';
?>
<style><?= $style ?></style>
<?= $markup ?>
<script>window.PCV_API_BASE = <?= json_encode($web->apiBase, JSON_UNESCAPED_SLASHES) ?>;</script>
<script><?= $script ?></script>
