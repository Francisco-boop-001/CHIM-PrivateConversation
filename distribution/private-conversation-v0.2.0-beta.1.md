# Private Conversation 0.2.0-beta.1 (CHIM 4) — New engine, lighter clipboard

Pick a cast for a Pair, Group, or Free scene—or let one NPC think aloud without turning the Dragonborn into a mandatory listener. This pre-release targets **CHIM 4 (`v4.0.0-beta.1`)** only. CHIM and the model still own the response; I just traded the sprawling cardboard fortress for a lighter clipboard.

> **Using Legacy CHIM?** Stay on [Private Conversation 0.1.25 BETA](https://github.com/Francisco-boop-001/CHIM-PrivateConversation/releases/tag/private_conversation-v0.1.25). The `0.2.0-beta.1` CHIM 4 plugin is a separate native API line and does not replace `0.1.25`.

## Install

Use the [PCV 0.2.0-beta.1 pre-release](https://github.com/Francisco-boop-001/CHIM-PrivateConversation/releases/tag/private-conversation-v0.2.0-beta.1) and choose one route:

- **MO2 (recommended):** install [`private-conversation-0.2.0-beta.1-chim4.zip`](https://github.com/Francisco-boop-001/CHIM-PrivateConversation/releases/download/private-conversation-v0.2.0-beta.1/private-conversation-0.2.0-beta.1-chim4.zip). It places `CHIM/Plugins/private-conversation/` directly under `Data/`. When Skyrim connects, `chim.dll` auto-syncs the server half to CHIM and PrismaUI loads the in-game panel directly from `Data/`.
- **Server-only (web UI testing):** copy the inner `CHIM/Plugins/private-conversation/` folder from the ZIP into your CHIM server’s `plugins/` folder, then run **Scan Server Folder** and enable **Private Conversation** in **Server Plugins**. The web panel lives at `/ui/plugin/private-conversation/web/`. The in-game PrismaUI panel still needs the folder in `Data/`.
- [`SHA256SUMS.txt`](https://github.com/Francisco-boop-001/CHIM-PrivateConversation/releases/download/private-conversation-v0.2.0-beta.1/SHA256SUMS.txt) covers the ZIP and its source hash ledger ([`private-conversation-0.2.0-beta.1-chim4.zip.sources.sha256`](https://github.com/Francisco-boop-001/CHIM-PrivateConversation/releases/download/private-conversation-v0.2.0-beta.1/private-conversation-0.2.0-beta.1-chim4.zip.sources.sha256)).

Keep one active copy. Do not install `0.1.25` into a CHIM 4 server.

## What’s inside

| Mode | Setup | What PCV does |
| --- | --- | --- |
| **Solo** | Choose one nearby NPC. | Queues one waking self-reflection through the `solo-fixed-say` worker (`llm()->chat()` + `game()->say(..., ['voice' => true])`). The Player is not a dialogue partner, and no Director model is required. |
| **Pair** | Choose two nearby NPCs. | Uses native full plugin turns (`rechat: false`). One send starts an automatic alternating exchange up to **Turns per send** (default 4, configurable 1–8). |
| **Group** | Choose three or four nearby NPCs. | Round-robin automatic rotation across the cast up to **Turns per send** (default 1, configurable 1–8). |
| **Free** | Choose two to six nearby NPCs. | Same round-robin rotation across your chosen cast up to **Turns per send** (default 1, configurable 1–8). |

- **Both interfaces included:** Shared UI works inside Skyrim’s PrismaUI **Plugins** window (`ingame/index.html`) and in CHIM’s web UI (`/ui/plugin/private-conversation/web/`).
- **Scene options:** **Include me in the scene** (off in Solo), **Bystanders** (`exclude` or `silent`), **Turn length** (`short` / `normal` / `long`), **Allow CHIM actions** (off by default), and optional **Scene card**.
- **Controls & cleanup:** **Pause**, **Resume**, **End scene**, ordinary player speech, and save loads stop future automatic turns. Pending Solo reflections are cancelled on **Pause** and re-checked right before `game()->say()` so a reflection that finishes generating after **Pause** or **End** stays quiet.
- **No session ceiling:** Bounded ring buffers (`transcript` ≤ 16, `recentTurns` ≤ 10, `recentRequestIds` ≤ 16) replace the old 63-operation cap, and stale turn/worker claims expire automatically (`150s` / `90s`).
- **Lightweight dedup:** Each send carries a `requestId` so a retried POST returns `duplicate: true` instead of firing the same line twice.

## Optional Mind Poisoning integration

If [**Mind Poisoning `0.2.0-beta.1`**](https://github.com/Francisco-boop-001/CHIM-MindPoisoning/releases/tag/mind_poisoning-v0.2.0-beta.1) (CHIM 4) is installed and enabled (`"suggests": {"mind-poisoning": "^0.2.0-beta.1"}`), PCV hands each spoken Solo reflection to `reflection->evaluateReflection(...)` right after `game()->say()` succeeds—no Director Mode required. If Mind Poisoning is absent, disabled, or throws, Solo speech still completes normally.

## Limits & verification status

- **Player Spectator:** Pair, Group, and Free use full native turns and require CHIM global **Player Spectator** (`player.spectator`) turned off. Solo does not need it.
- **Audio & memory:** “Private” scopes the current request context, not physical reality. Nearby actors still hear in-game audio normally, and CHIM’s normal memory/witness rules apply.
- **Actions & cancellation:** Action hiding uses CHIM’s 128-name `withoutActions()` budget; dynamic or overflow actions can remain. Already-queued speech cannot be cancelled by PCV.
- **Department:** Compatibility with the unreleased Department CHIM 4 candidate is left to Department’s author to align with this simplified API.
- **Evidence boundary:** Verified offline against CHIM `v4.0.0-beta.1` (`1e383fb08b04a4d407d379f0a9a3d286f72ba746`): LF-only UTF-8, PHP 8.4.29 lint (7/7), real CHIM 4 `ManifestReader`, PHPUnit (`13/13`, 412 assertions), Node UI tests (`2/2`), and deterministic archive verification (12 members). Live CHIM 4 + Skyrim LLM, TTS, and audible playback testing is the next step—this pre-release has not been played in-game yet.

The llama brought a lighter clipboard. Now let’s see how it behaves on opening night.
