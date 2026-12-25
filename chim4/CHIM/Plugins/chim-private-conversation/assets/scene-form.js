/*
 * The scene form both pages share: web/index.php (Server Plugins page) and ingame/index.html (in-game Plugins
 * window). Each page passes a call(method, path, body) function that reaches this plugin's routes and resolves
 * with {status, body}; status 0 means no answer. The form reads GET state, stages with POST arm and clears with
 * POST end. It checks again every 15 seconds while the page is visible.
 */
(function () {
    'use strict';

    var MODE_LABELS = {pair: 'Pair', group: 'Group', free: 'Free Scene', solo: 'Solo Reflection'};
    var POLL_MS = 15000;

    // Makes one element with optional text and attributes.
    function el(tag, text, attrs) {
        var node = document.createElement(tag);
        if (text) { node.textContent = text; }
        Object.keys(attrs || {}).forEach(function (key) { node.setAttribute(key, attrs[key]); });
        return node;
    }

    // Makes a labelled row holding one control; modes lists the modes it shows in.
    function row(label, control, modes) {
        var wrap = el('label', null, {'class': 'pcv-row'});
        if (modes) { wrap.setAttribute('data-modes', modes); }
        if (control.type === 'checkbox') {
            wrap.appendChild(control);
            wrap.appendChild(document.createTextNode(' ' + label));
        } else {
            var caption = el('span', label);
            wrap.appendChild(caption);
            wrap.appendChild(control);
            wrap.caption = caption;
        }
        return wrap;
    }

    function select(options) {
        var node = el('select');
        options.forEach(function (option) { node.appendChild(el('option', option[1], {value: option[0]})); });
        return node;
    }

    function minutes(seconds) {
        var value = Math.max(1, Math.round((seconds || 0) / 60));
        return value + (value === 1 ? ' minute' : ' minutes');
    }

    // Describes one staged or active scene in a short sentence.
    function describe(scene) {
        var cast = scene.mode === 'free' && !scene.members.length
            ? 'up to ' + scene.free_count + ' nearest NPCs'
            : scene.members.map(function (member) { return member.name; }).join(', ');
        var parts = [MODE_LABELS[scene.mode] || scene.mode, cast];
        parts.push(scene.exclude_player ? 'player excluded' : 'player included');
        parts.push(scene.bystanders === 'silent' ? 'others present but silent' : 'others excluded');
        if (scene.pace !== 'normal') { parts.push(scene.pace + ' turns'); }
        var groups = scene.action_groups || [];
        parts.push(groups.length ? groups.join(' and ') + ' actions' : 'talk only');
        return parts.join(' · ');
    }

    window.PcvSceneForm = {
        mount: function (root, call) {
            var playthroughId = null;
            var busy = false;

            var status = el('p', 'Checking...', {'class': 'pcv-status', role: 'status'});
            var notice = el('p', '', {'class': 'pcv-notice'});
            var mode = select([['pair', 'Pair'], ['group', 'Group'], ['free', 'Free Scene'], ['solo', 'Solo Reflection']]);
            var actors = [select([]), select([]), select([]), select([])];
            var opener = select([['auto', 'Auto']]);
            var freeCount = select([['2', '2'], ['3', '3'], ['4', '4'], ['5', '5'], ['6', '6']]);
            freeCount.value = '6';
            var excludePlayer = el('input', null, {type: 'checkbox'});
            excludePlayer.checked = true;
            var bystanders = select([['exclude', 'Exclude From This Conversation'], ['silent', 'Present But Silent']]);
            var card = el('input', null, {type: 'text', maxlength: '300', placeholder: 'One line of setting or mood'});
            var pace = select([['short', 'Short'], ['normal', 'Normal'], ['long', 'Long']]);
            pace.value = 'normal';
            var personal = el('input', null, {type: 'checkbox'});
            var physical = el('input', null, {type: 'checkbox'});
            var armButton = el('button', 'Arm Or Update On Next Input', {type: 'button'});
            var endButton = el('button', 'End Now', {type: 'button'});
            var refreshButton = el('button', 'Refresh', {type: 'button'});
            var message = el('p', '', {'class': 'pcv-message', role: 'alert'});

            var rowA = row('NPC A', actors[0], 'pair group solo');
            var rows = [
                row('Mode', mode),
                rowA,
                row('NPC B', actors[1], 'pair group'),
                row('NPC C (Optional)', actors[2], 'group'),
                row('NPC D (Optional)', actors[3], 'group'),
                row('Who Speaks First', opener, 'pair group'),
                row('How Many (Free Scene)', freeCount, 'free'),
                row('Exclude The Player', excludePlayer, 'pair group'),
                row('Other NPCs', bystanders),
                row('Scene Card (Optional)', card),
                row('Turn Length', pace, 'pair group free'),
                row('Personal Actions (Eat Or Drink, Toast, Take A Seat)', personal),
                row('Physical Actions (Brawl Or Surrender, With The Player)', physical, 'pair group')
            ];
            var form = el('div', null, {'class': 'pcv-form'});
            rows.forEach(function (node) { form.appendChild(node); });
            var buttons = el('div', null, {'class': 'pcv-buttons'});
            [armButton, endButton, refreshButton].forEach(function (button) { buttons.appendChild(button); });
            var help = el('p', 'Arm queues the scene; it does not start dialogue. Your next ordinary line in game starts it. '
                + 'Type "end scene" to end it, or "wrap up: <how they part>" for a closing line.', {'class': 'pcv-help'});
            [status, notice, form, buttons, message, help].forEach(function (node) { root.appendChild(node); });

            // Shows the rows of the chosen mode and keeps the opener list to the chosen NPCs.
            function layout() {
                rows.forEach(function (node) {
                    var modes = node.getAttribute('data-modes');
                    node.style.display = !modes || modes.split(' ').indexOf(mode.value) !== -1 ? '' : 'none';
                });
                rowA.caption.textContent = mode.value === 'solo' ? 'Reflecting NPC' : 'NPC A';
                var previous = opener.value;
                while (opener.options.length > 1) { opener.remove(1); }
                chosen().forEach(function (id) {
                    var option = actors[0].querySelector('option[value="' + id + '"]');
                    opener.appendChild(el('option', option ? option.textContent : id, {value: id}));
                });
                opener.value = opener.querySelector('option[value="' + previous + '"]') ? previous : 'auto';
            }

            // Returns the NPC ids chosen for the current mode.
            function chosen() {
                var count = {pair: 2, group: 4, solo: 1, free: 0}[mode.value];
                return actors.slice(0, count).map(function (node) { return node.value; }).filter(function (value) { return value !== ''; });
            }

            // Refills the NPC lists, keeping a choice that is still offered, or every choice after a playthrough change.
            function fillActors(list, scene, reset) {
                var known = {};
                var options = [];
                list.forEach(function (actor) {
                    known[actor.id] = true;
                    options.push([String(actor.id), actor.name + (actor.source === 'party' ? ' (Party)' : '')]);
                });
                [scene.active, scene.pending].forEach(function (staged) {
                    (staged && staged.members || []).forEach(function (member) {
                        if (!known[member.id]) {
                            known[member.id] = true;
                            options.push([String(member.id), member.name + ' (In Scene)']);
                        }
                    });
                });
                actors.forEach(function (node, index) {
                    var keep = reset ? '' : node.value;
                    while (node.options.length) { node.remove(0); }
                    node.appendChild(el('option', index < 2 ? 'Choose An NPC' : 'None', {value: ''}));
                    options.forEach(function (option) { node.appendChild(el('option', option[1], {value: option[0]})); });
                    node.value = known[keep] ? keep : '';
                });
            }

            // Draws the answer of any route.
            function draw(body) {
                var reset = playthroughId !== null && body.playthrough_id !== playthroughId;
                playthroughId = body.playthrough_id;
                var scene = body.scene || {status: 'off'};
                if (!playthroughId) {
                    status.textContent = 'Load a save to stage a scene.';
                } else if (scene.status === 'off') {
                    status.textContent = 'No scene is staged.';
                } else {
                    var lines = [];
                    if (scene.active) {
                        lines.push((scene.status === 'closing' ? 'Closing: ' : 'Active: ') + describe(scene.active)
                            + '. Ends after ' + minutes(scene.active.expires_in) + ' without a scene turn.');
                        if (scene.active.last_problem) { lines.push('Last check: ' + scene.active.last_problem + '.'); }
                    }
                    if (scene.pending) {
                        lines.push((scene.active ? 'Queued replacement: ' : 'Waiting for your next line: ') + describe(scene.pending)
                            + '. Expires in ' + minutes(scene.pending.expires_in) + '.');
                    }
                    status.textContent = lines.join(' ');
                }
                notice.textContent = scene.notice && scene.notice.text ? scene.notice.text : '';
                var list = body.candidates && body.candidates.actors || [];
                fillActors(list, scene, reset);
                if (reset) { mode.value = 'pair'; }
                if (!list.length && playthroughId && !message.textContent) {
                    message.textContent = 'No nearby NPCs reported yet. Stand near them in game, then Refresh.';
                }
                layout();
            }

            // Calls a route and draws its answer, or shows why it failed.
            function send(method, path, payload) {
                if (busy) { return; }
                busy = true;
                if (method !== 'GET') { message.textContent = ''; }
                call(method, path, payload).then(function (answer) {
                    busy = false;
                    var body = answer && answer.body;
                    if (answer && answer.status === 200 && body) {
                        if (method !== 'GET') { message.textContent = path === 'arm' ? 'Staged. Send your next line in game.' : 'Scene ended.'; }
                        draw(body);
                    } else if (body && body.message) {
                        message.textContent = body.message;
                        if (body.error === 'stale_page') { send('GET', 'state'); }
                    } else {
                        message.textContent = "Can't reach the server. Check the connection and Refresh.";
                    }
                });
            }

            mode.addEventListener('change', layout);
            actors.forEach(function (node) { node.addEventListener('change', layout); });
            armButton.addEventListener('click', function () {
                send('POST', 'arm', {
                    playthrough_id: playthroughId,
                    mode: mode.value,
                    actor_ids: chosen().map(Number),
                    opener: opener.value === 'auto' ? 'auto' : Number(opener.value),
                    free_count: Number(freeCount.value),
                    exclude_player: excludePlayer.checked,
                    bystanders: bystanders.value,
                    card: card.value,
                    pace: pace.value,
                    action_groups: [[personal, 'personal'], [physical, 'physical']].filter(function (pick) {
                        return pick[0].checked && pick[0].parentNode.style.display !== 'none';
                    }).map(function (pick) { return pick[1]; })
                });
            });
            endButton.addEventListener('click', function () { send('POST', 'end', {playthrough_id: playthroughId}); });
            refreshButton.addEventListener('click', function () { message.textContent = ''; send('GET', 'state'); });
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) { send('GET', 'state'); }
            });
            setInterval(function () {
                if (!document.hidden) { send('GET', 'state'); }
            }, POLL_MS);
            layout();
            send('GET', 'state');
        }
    };
}());
