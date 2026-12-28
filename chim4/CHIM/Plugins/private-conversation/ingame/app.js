(function (root) {
  "use strict";

  const MODE_BOUNDS = Object.freeze({
    solo: [1, 1],
    pair: [2, 2],
    group: [3, 4],
    free: [2, 6]
  });

  function createApiClient(bridge, fetchFn, apiBase) {
    return async function call(method, path, body) {
      if (bridge && typeof bridge.callRoute === "function") {
        const answer = await bridge.callRoute(method, path, body === undefined ? {} : { body });
        if (!answer || answer.httpStatus !== 200) {
          return { ok: false, error: "transport", message: "Could not reach the CHIM server." };
        }
        return answer.body && typeof answer.body === "object"
          ? answer.body
          : { ok: false, error: "invalid_response", message: "Unexpected response from server." };
      }

      if (typeof fetchFn === "function" && apiBase) {
        const base = String(apiBase).replace(/\/+$/, "") + "/";
        const response = await fetchFn(base + path, {
          method,
          headers: body === undefined ? {} : { "Content-Type": "application/json" },
          body: body === undefined ? undefined : JSON.stringify(body)
        });
        const data = await response.json().catch(function () { return null; });
        return data && typeof data === "object"
          ? data
          : { ok: false, error: "invalid_response", message: "Unexpected response from server." };
      }

      return { ok: false, error: "no_transport", message: "CHIM bridge is unavailable." };
    };
  }

  function init(doc, options) {
    const opts = options || {};
    const bridge = opts.bridge !== undefined ? opts.bridge : root.chimPlugin;
    const fetchFn = opts.fetch !== undefined ? opts.fetch : (typeof root.fetch === "function" ? root.fetch.bind(root) : null);
    const apiBase = opts.apiBase !== undefined ? opts.apiBase : (root.PCV_API_BASE || null);
    const setTimer = opts.setTimeout || root.setTimeout.bind(root);
    const clearTimer = opts.clearTimeout || root.clearTimeout.bind(root);
    const api = createApiClient(bridge, fetchFn, apiBase);

    const $ = function (id) { return doc.getElementById(id); };
    const el = {
      windowNav: $("window-nav"),
      back: $("back-button"),
      close: $("close-button"),
      statusDot: $("status-dot"),
      phase: $("phase"),
      sceneSummary: $("scene-summary"),
      refresh: $("refresh-button"),
      notice: $("notice"),
      spectatorBanner: $("spectator-banner"),
      castMeta: $("cast-meta"),
      mode: $("scene-mode"),
      bystanders: $("bystanders"),
      turnLength: $("turn-length"),
      maxTurnsField: $("max-turns-field"),
      maxTurns: $("max-turns"),
      includePlayer: $("include-player"),
      allowActionsField: $("allow-actions-field"),
      allowActions: $("allow-actions"),
      castCount: $("cast-count"),
      actors: $("actor-options"),
      sceneCard: $("scene-card"),
      arm: $("arm-button"),
      pause: $("pause-button"),
      resume: $("resume-button"),
      end: $("end-button"),
      directPanel: $("direct-panel"),
      liveProgress: $("live-progress"),
      routingRow: $("routing-row"),
      speaker: $("speaker"),
      listener: $("listener"),
      inputLabel: $("input-label"),
      turnText: $("turn-text"),
      send: $("send-button"),
      inputHelp: $("input-help"),
      soloStatus: $("solo-status"),
      recentTurns: $("recent-turns")
    };

    let state = {
      phase: "off",
      scene: null,
      activeTurn: null,
      pendingSolo: null,
      recentTurns: [],
      spectatorEnabled: null,
      playthroughActive: true
    };
    let castActors = [];
    let selectedActorIds = new Set();
    let pollTimer = null;
    let busy = false;

    if (!bridge && el.windowNav) {
      el.windowNav.hidden = true;
    }

    function newRequestId() {
      if (root.crypto && typeof root.crypto.randomUUID === "function") {
        return root.crypto.randomUUID();
      }
      return "pcv-" + Date.now().toString(36) + "-" + Math.random().toString(36).slice(2, 10);
    }

    function showNotice(message, kind) {
      if (!el.notice) return;
      if (!message) {
        el.notice.hidden = true;
        el.notice.textContent = "";
        el.notice.className = "notice";
        return;
      }
      el.notice.hidden = false;
      el.notice.textContent = message;
      el.notice.className = kind === "error" ? "notice notice-error" : (kind === "warn" ? "notice notice-warn" : "notice");
    }

    function syncModeControls() {
      const mode = el.mode.value;
      const isSolo = mode === "solo";
      el.includePlayer.disabled = isSolo;
      if (isSolo) el.includePlayer.checked = false;
      if (el.maxTurnsField) el.maxTurnsField.hidden = isSolo;
      if (el.allowActionsField) el.allowActionsField.hidden = isSolo;

      const [min, max] = MODE_BOUNDS[mode] || [1, 1];
      const count = selectedActorIds.size;
      if (el.castCount) {
        el.castCount.textContent = min === max
          ? "(" + count + "/" + min + " selected)"
          : "(" + count + " selected · need " + min + "–" + max + ")";
      }
      if (el.arm) {
        el.arm.disabled = busy || count < min || count > max;
      }
    }

    function renderCast() {
      el.actors.innerHTML = "";
      if (castActors.length === 0) {
        const empty = doc.createElement("p");
        empty.className = "muted";
        empty.textContent = "No nearby NPCs reported yet. Speak once or move near an NPC, then click Refresh.";
        el.actors.appendChild(empty);
        syncModeControls();
        return;
      }
      const validIds = new Set(castActors.map(function (a) { return a.characterId; }));
      selectedActorIds = new Set(Array.from(selectedActorIds).filter(function (id) { return validIds.has(id); }));

      castActors.forEach(function (actor) {
        const label = doc.createElement("label");
        label.className = "actor-chip";
        const checkbox = doc.createElement("input");
        checkbox.type = "checkbox";
        checkbox.value = String(actor.characterId);
        checkbox.checked = selectedActorIds.has(actor.characterId);
        checkbox.addEventListener("change", function () {
          if (checkbox.checked) selectedActorIds.add(actor.characterId);
          else selectedActorIds.delete(actor.characterId);
          syncModeControls();
        });
        const span = doc.createElement("span");
        span.textContent = actor.name;
        label.appendChild(checkbox);
        label.appendChild(span);
        el.actors.appendChild(label);
      });
      syncModeControls();
    }

    function fillSelect(select, options, preferredValue) {
      const prev = preferredValue !== undefined ? String(preferredValue) : select.value;
      select.innerHTML = "";
      options.forEach(function (opt) {
        const option = doc.createElement("option");
        option.value = String(opt.value);
        option.textContent = opt.label;
        select.appendChild(option);
      });
      if (options.some(function (opt) { return String(opt.value) === prev; })) {
        select.value = prev;
      } else if (options.length > 0) {
        select.value = String(options[0].value);
      } else {
        select.value = "";
      }
    }

    function syncListenerOptions(scene) {
      if (!scene || scene.mode === "solo") return;
      const speakerId = Number(el.speaker.value);
      const optsList = [];
      if (scene.includePlayer) {
        optsList.push({ value: 0, label: "You (Player)" });
      }
      scene.actors.forEach(function (actor) {
        if (actor.characterId !== speakerId) {
          optsList.push({ value: actor.characterId, label: actor.name });
        }
      });
      fillSelect(el.listener, optsList);
      updateSendButton(scene);
    }

    function updateSendButton(scene) {
      if (!scene) return;
      const isSolo = scene.mode === "solo";
      const listenerId = isSolo ? 0 : Number(el.listener.value);
      const hasActive = !!state.activeTurn || (state.pendingSolo && (state.pendingSolo.status === "pending" || state.pendingSolo.status === "running"));

      if (isSolo) {
        el.inputLabel.textContent = "Reflection direction";
        el.send.textContent = "Reflect aloud";
        el.inputHelp.textContent = "One spoken thought for the selected NPC. Player is not addressed.";
      } else if (scene.includePlayer) {
        el.inputLabel.textContent = "What you say";
        el.send.textContent = listenerId > 0 && scene.maxTurns > 1 ? "Speak & start exchange" : "Speak turn";
        el.inputHelp.textContent = "Sent as your character's spoken line.";
      } else {
        el.inputLabel.textContent = "Direction for the NPC";
        el.send.textContent = scene.maxTurns > 1 ? "Start exchange (" + scene.maxTurns + " turns)" : "Queue turn";
        el.inputHelp.textContent = "Guides the NPC; not spoken as your character.";
      }
      el.send.disabled = busy || hasActive || state.phase !== "armed";
    }

    function renderStatus() {
      const phase = state.phase || "off";
      const scene = state.scene;
      el.phase.textContent = phase === "armed" ? "Armed" : (phase === "paused" ? "Paused" : "Off");
      el.statusDot.className = "status-dot " + phase;

      if (scene) {
        const names = scene.actors.map(function (a) { return a.name; }).join(", ");
        el.sceneSummary.textContent = scene.mode.toUpperCase() + " · " + names;
      } else {
        el.sceneSummary.textContent = "No scene armed";
      }

      if (el.spectatorBanner) {
        const needsOff = scene ? scene.mode !== "solo" : el.mode.value !== "solo";
        el.spectatorBanner.hidden = !(state.spectatorEnabled === true && needsOff);
      }

      el.pause.hidden = phase !== "armed";
      el.resume.hidden = phase !== "paused";
      el.end.hidden = phase === "off" && !scene;

      if (phase === "armed" && scene) {
        el.directPanel.hidden = false;
        const isSolo = scene.mode === "solo";
        el.routingRow.hidden = isSolo;
        if (!isSolo) {
          fillSelect(el.speaker, scene.actors.map(function (a) {
            return { value: a.characterId, label: a.name };
          }));
          syncListenerOptions(scene);
        } else {
          updateSendButton(scene);
        }

        if (state.activeTurn) {
          el.liveProgress.textContent = "Turn " + state.activeTurn.turnNumber + " of " + state.activeTurn.maxTurns +
            ": " + state.activeTurn.speakerName + " → " + state.activeTurn.listenerName;
        } else if (state.pendingSolo && (state.pendingSolo.status === "pending" || state.pendingSolo.status === "running")) {
          el.liveProgress.textContent = "Solo reflection " + state.pendingSolo.status + "...";
        } else {
          el.liveProgress.textContent = "Ready";
        }
      } else {
        el.directPanel.hidden = true;
      }

      if (state.pendingSolo) {
        el.soloStatus.hidden = false;
        const s = state.pendingSolo;
        if (s.status === "done" && s.line) {
          el.soloStatus.textContent = s.speakerName + " reflected: \"" + s.line + "\"";
        } else if (s.status === "cancelled") {
          el.soloStatus.textContent = "Solo reflection was cancelled.";
        } else if (s.status === "failed") {
          el.soloStatus.textContent = "Solo reflection failed (" + (s.error || "unknown") + ").";
        } else {
          el.soloStatus.textContent = s.speakerName + " reflection is " + s.status + "...";
        }
      } else {
        el.soloStatus.hidden = true;
      }

      el.recentTurns.innerHTML = "";
      const recent = Array.isArray(state.recentTurns) ? state.recentTurns.slice().reverse() : [];
      if (recent.length === 0) {
        const li = doc.createElement("li");
        li.className = "muted";
        li.textContent = "No turns yet.";
        el.recentTurns.appendChild(li);
      } else {
        recent.forEach(function (item) {
          const li = doc.createElement("li");
          li.className = "recent-item";
          const main = doc.createElement("span");
          main.textContent = item.speaker + " → " + item.listener + (item.line ? ": \"" + item.line + "\"" : "");
          const badge = doc.createElement("span");
          badge.className = "recent-badge";
          badge.textContent = item.reason ? item.status + " (" + item.reason + ")" : item.status;
          li.appendChild(main);
          li.appendChild(badge);
          el.recentTurns.appendChild(li);
        });
      }

      syncModeControls();
      schedulePoll();
    }

    function needsPolling() {
      if (state.activeTurn) return true;
      return !!(state.pendingSolo && (state.pendingSolo.status === "pending" || state.pendingSolo.status === "running"));
    }

    function stopPoll() {
      if (pollTimer !== null) {
        clearTimer(pollTimer);
        pollTimer = null;
      }
    }

    function schedulePoll() {
      stopPoll();
      if (!needsPolling()) return;
      pollTimer = setTimer(function () {
        pollTimer = null;
        refreshStatus();
      }, 2000);
    }

    async function refreshStatus() {
      const answer = await api("GET", "status");
      if (answer && answer.ok) {
        state = answer;
        renderStatus();
      } else if (answer && answer.message) {
        showNotice(answer.message, "error");
      }
    }

    async function refreshAll() {
      showNotice("");
      const [castRes, statusRes] = await Promise.all([api("GET", "cast"), api("GET", "status")]);
      if (castRes && castRes.ok) {
        castActors = Array.isArray(castRes.actors) ? castRes.actors : [];
        if (el.castMeta) {
          el.castMeta.textContent = castActors.length + " nearby";
        }
        renderCast();
      }
      if (statusRes && statusRes.ok) {
        state = statusRes;
        renderStatus();
      } else if (statusRes && statusRes.message) {
        showNotice(statusRes.message, "error");
      }
    }

    async function withBusy(fn) {
      if (busy) return;
      busy = true;
      syncModeControls();
      if (state.scene) updateSendButton(state.scene);
      try {
        await fn();
      } finally {
        busy = false;
        syncModeControls();
        if (state.scene) updateSendButton(state.scene);
      }
    }

    el.mode.addEventListener("change", function () {
      if (el.mode.value === "pair") el.maxTurns.value = "4";
      else if (el.mode.value === "group" || el.mode.value === "free") el.maxTurns.value = "1";
      syncModeControls();
      if (el.spectatorBanner) {
        const needsOff = state.scene ? state.scene.mode !== "solo" : el.mode.value !== "solo";
        el.spectatorBanner.hidden = !(state.spectatorEnabled === true && needsOff);
      }
    });
    el.speaker.addEventListener("change", function () { syncListenerOptions(state.scene); });
    el.listener.addEventListener("change", function () { updateSendButton(state.scene); });
    el.refresh.addEventListener("click", refreshAll);

    el.arm.addEventListener("click", function () {
      return withBusy(async function () {
        showNotice("");
        const mode = el.mode.value;
        const payload = {
          mode,
          actorIds: Array.from(selectedActorIds),
          includePlayer: mode === "solo" ? false : el.includePlayer.checked,
          bystanders: el.bystanders.value,
          turnLength: el.turnLength.value,
          allowActions: mode === "solo" ? false : el.allowActions.checked,
          maxTurns: mode === "solo" ? 1 : Number(el.maxTurns.value),
          sceneCard: el.sceneCard.value
        };
        const answer = await api("POST", "arm", payload);
        if (answer && answer.ok) {
          state = answer;
          showNotice("Scene armed.", "info");
          renderStatus();
        } else {
          showNotice((answer && answer.message) || "Could not arm scene.", "error");
        }
      });
    });

    el.send.addEventListener("click", function () {
      return withBusy(async function () {
        showNotice("");
        const text = el.turnText.value.trim();
        if (!text) {
          showNotice("Enter a direction or line first.", "warn");
          return;
        }
        const scene = state.scene;
        const payload = { text, requestId: newRequestId() };
        if (scene && scene.mode !== "solo") {
          payload.speakerCharacterId = Number(el.speaker.value);
          payload.listenerCharacterId = Number(el.listener.value);
        }
        const answer = await api("POST", "send", payload);
        if (answer && answer.ok) {
          state = answer;
          el.turnText.value = "";
          showNotice(scene && scene.mode === "solo" ? "Solo reflection queued." : "Turn queued.", "info");
          renderStatus();
        } else {
          showNotice((answer && answer.message) || "Could not send turn.", "error");
        }
      });
    });

    el.pause.addEventListener("click", function () {
      return withBusy(async function () {
        const answer = await api("POST", "pause");
        if (answer && answer.ok) {
          state = answer;
          showNotice("Scene paused.", "info");
          renderStatus();
        } else {
          showNotice((answer && answer.message) || "Could not pause scene.", "error");
        }
      });
    });

    el.resume.addEventListener("click", function () {
      return withBusy(async function () {
        const answer = await api("POST", "resume");
        if (answer && answer.ok) {
          state = answer;
          showNotice("Scene resumed.", "info");
          renderStatus();
        } else {
          showNotice((answer && answer.message) || "Could not resume scene.", "error");
        }
      });
    });

    el.end.addEventListener("click", function () {
      return withBusy(async function () {
        const answer = await api("POST", "end");
        if (answer && answer.ok) {
          state = answer;
          showNotice("Scene ended.", "info");
          renderStatus();
        } else {
          showNotice((answer && answer.message) || "Could not end scene.", "error");
        }
      });
    });

    if (el.back) {
      el.back.addEventListener("click", function () {
        if (bridge && typeof bridge.back === "function") bridge.back();
      });
    }
    if (el.close) {
      el.close.addEventListener("click", function () {
        stopPoll();
        if (bridge && typeof bridge.close === "function") bridge.close();
      });
    }

    const ready = refreshAll();
    return { ready, refreshAll, refreshStatus, stopPoll };
  }

  const exported = { MODE_BOUNDS, createApiClient, init };
  if (typeof module !== "undefined" && module.exports) {
    module.exports = exported;
  }
  if (root.document && typeof root.document.getElementById === "function" && !root.PCV_DISABLE_AUTO_INIT) {
    root.addEventListener("DOMContentLoaded", function () { init(root.document); });
  }
}(typeof globalThis !== "undefined" ? globalThis : this));
