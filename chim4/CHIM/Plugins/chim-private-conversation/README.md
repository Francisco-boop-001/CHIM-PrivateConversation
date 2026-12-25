# Private Conversation for CHIM

**PRE-ALPHA port.** This folder is Private Conversation (PCV) for CHIM, the new CHIM (4.0.0 Beta). The
CHIM (Legacy) version in `server/` is unchanged. Both can stay in this repository; install the one that matches
your CHIM.

Want two NPCs to trade gossip while the Dragonborn stays out of it, or one to think aloud to no one? Stage the
scene on the Plugin Page or in game, then send one ordinary line. That line starts the scene.

## Install

### CHIM

1. Install the repository's `chim4/` folder as one MO2 or Vortex mod, so `CHIM/Plugins/chim-private-conversation/`
   lands directly under the game's `Data/`. This plugin has no ESP, Papyrus or DLL.
2. Start Skyrim with CHIM. CHIM uploads the plugin to the CHIM server and turns it on when the game connects.
3. Open it from **CHIM menu > Plugins > Private Conversation > Open** in game, or **Settings > Tools > Server
   Plugins > Private Conversation > Open** in the browser.

### CHIM (Legacy)

Unchanged: follow [Install and update](../../../../README.md#install-and-update) in the main README.

## Use

1. Open the page. Wait for **No scene is staged** and the NPC list (the NPCs the game last saw around you, and
   your party).
2. Choose a mode:

   | Mode | Cast |
   | --- | --- |
   | **Pair** | NPC A and NPC B. |
   | **Group** | NPC A and B, plus optional C and D. An unavailable member is dropped while two remain. |
   | **Free Scene** | Up to **How Many (Free Scene)** of the nearest NPCs CHIM knows, fixed when the scene starts. |
   | **Solo Reflection** | One **Reflecting NPC** who thinks aloud, addressed to no one. |

3. Set **Exclude The Player** (Pair and Group), **Other NPCs** (**Exclude From This Conversation** or **Present But
   Silent**), an optional **Scene Card** (one line, up to 300 characters), **Turn Length** and **Allow Actions In The
   Scene**.
4. Click **Arm Or Update On Next Input**. This queues the scene; it does not start dialogue.
5. Send one ordinary typed or spoken line in game. That line starts the scene and goes to the member who opens:
   the member named earliest in your line, else **Who Speaks First**, else NPC A (Free: the NPC you face if a
   member, else the nearest).
6. Click **End Now**, type `end scene`, or type `wrap up: <how they part>` for one closing line. In Solo, `wrap up`
   ends the reflection.

A staged scene expires after 15 minutes, an active one after an hour without a scene turn. The page checks again
every 15 seconds while it is visible.

## How the CHIM (Legacy) version maps to CHIM

| CHIM (Legacy) | CHIM |
| --- | --- |
| `preprocessing.php` and `prerequest.php`: start the staged scene on the next Standard input, pick the opener, switch the NPC profile | `dialogue.request.received`: checks the cast against the NPCs present for the line and sends it to the opener with `withListener()` |
| `context_pre.php`, `context.php`, `json_response_custom.php`: scene context, audience, listener enum, action list | `dialogue.context.sections`: the `private_conversation` prompt section, `withForcedListener()` for a pair, bystanders left out of the nearby lists, `withoutActions()` for a talk-only scene |
| Rechat clamping, solo "no rechat", background narration pause | `dialogue.unprompted.decide`: Rechat narrowed to members, skipped for Solo and after a wrap-up; idle lines, comments, narration, Director moments and greetings wait while bystanders are excluded |
| `end scene` and `wrap up: ...` | The same commands, read in `dialogue.request.received` |
| `index.php` Plugin Page, CSRF form, state readback | `web/index.php` page and `ingame/index.html` in-game page, both drawing `assets/scene-form.js` over the routes `GET state`, `POST arm`, `POST end`. A page drawn for another playthrough is refused with 409. |
| File state under a private temp root, per playthrough identity | `saveStore()`, per playthrough, rewound by loading an older save |
| Background and wide presence reports | The line's own present actors, and the game's last nearby report for the page's list |
| `log.php`, Operational logs page, `diagnostics.php` | Lines under `Plugin:chim-private-conversation` in CHIM's Server Logs |

## Not ported yet

- **Mind Poisoning reflection and reply registration** (`reflection.php`, `reflection_receipt.php`, the `_speech`
  ACK in `prerequest.php`, `postrequest.php`, `prepostrequest.php`): it depends on the CHIM (Legacy) Mind Poisoning
  API, which has no CHIM version yet.
- **Scene action groups** (Personal, Physical, Intimate) and the per-target action post-filter: CHIM's action
  names differ and SHARMAT's actions are not part of CHIM. CHIM has one switch instead: **Allow Actions In The
  Scene** keeps CHIM's offered actions and asks the model to act only toward the scene; off, the actions CHIM
  lists for the turn are hidden and the prompt asks for talk only.
- **SHARMAT listener pin** (`AIAGENTNSFW_FORCE_SCENE_LISTENER`): no CHIM equivalent.
- **The installation guard and duplicate-copy recovery** (`installation_guard.php`): CHIM installs one copy per
  plugin id.
- **Stopping Continue Speaking**: CHIM (Legacy) stopped a continue request in Solo and when the player was
  excluded. CHIM sends Continue Speaking as an observation turn, which `dialogue.request.received` never sees, so
  the port cannot stop it. A member who continues still gets the scene rules.
- **The listener enum for groups**: CHIM can fix one listener, so a pair's reply goes to the other member, while a
  group's addressee is asked for in the prompt and Rechat stays among the members.

## Differences

- In a scene that excludes the player, the player's line is still stored as the player's line; the prompt tells
  the model to treat it as scene direction. CHIM (Legacy) rewrote it as an instruction.
- A whispered or close line is refused while a scene is active, as Close and Whisper were in CHIM (Legacy).
- After five minutes of failed eligibility checks, the refused line also ends the scene.
- **Show In-Game Notices** (Server Plugins, group **In Game**) shows a HUD line when a scene starts, ends or a line
  is refused.

## Files

| Path | Purpose |
| --- | --- |
| `plugin.json` | Manifest: hooks, the one setting, the page and the in-game page |
| `src/PrivateConversationPlugin.php` | Registers the hooks and the `state`, `arm` and `end` routes |
| `src/SceneRouting.php` | The three dialogue hooks |
| `src/SceneStore.php` | Scene state in `saveStore()`, form checks, the NPC list |
| `src/SceneText.php` | Commands, opener choice and the prompt lines |
| `web/index.php` | The page on Server Plugins |
| `ingame/index.html` | The page in the in-game Plugins window |
| `assets/scene-form.js` | The form both pages share |
