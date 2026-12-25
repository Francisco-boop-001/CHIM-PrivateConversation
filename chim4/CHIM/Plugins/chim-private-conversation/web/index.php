<?php

/**
 * The Private Conversation page on Server Plugins, at /ui/plugin/chim-private-conversation/web/.
 *
 * chim runs this file with $web (PluginWebRequest) and puts what it prints inside its page shell. The form itself is
 * assets/scene-form.js, which the in-game page uses too; here it calls the plugin's routes with fetch() under
 * $web->apiBase, a path, so the page works from any machine that reaches the server.
 */
declare(strict_types=1);

use Chim\Managers\PluginManager\Api\PluginWebRequest;

/** @var PluginWebRequest $web */

$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<style>
    .pcv { max-width: 44rem; }
    .pcv-row { display: flex; gap: 0.75rem; align-items: center; margin: 0 0 0.6rem; }
    .pcv-row > span { min-width: 12rem; }
    .pcv-row select, .pcv-row input[type=text] { flex: 1; min-width: 0; }
    .pcv-buttons { display: flex; flex-wrap: wrap; gap: 0.5rem; margin: 1rem 0; }
    .pcv-status { font-weight: 600; }
    .pcv-notice, .pcv-help { opacity: 0.8; }
    .pcv-message:empty, .pcv-notice:empty { display: none; }
    @media (max-width: 36rem) { .pcv-row { flex-direction: column; align-items: stretch; } .pcv-row > span { min-width: 0; } }
</style>
<section class="pcv" id="pcv-root"></section>
<script src="<?= $h($web->assetsBase) ?>scene-form.js"></script>
<script>
    (function () {
        'use strict';
        var base = <?= json_encode($web->apiBase, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        // Calls one of this plugin's routes and resolves with {status, body}; status 0 when no answer came.
        function call(method, path, body) {
            return fetch(base + path, {
                method: method,
                headers: {'Content-Type': 'application/json', Accept: 'application/json'},
                body: body === undefined ? undefined : JSON.stringify(body)
            }).then(function (response) {
                return response.json().then(function (json) { return {status: response.status, body: json}; },
                    function () { return {status: response.status, body: null}; });
            }, function () { return {status: 0, body: null}; });
        }
        window.PcvSceneForm.mount(document.getElementById('pcv-root'), call);
    }());
</script>
