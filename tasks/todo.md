# Private Conversation Mode Worklist

## Solo reflection and Mind Poisoning integration — 2026-09-30

- [x] Pin 0: freeze reviewed runtime/state/influence contracts and implementation plan.
- [x] Pin 1: backward-compatible solo state, unprofiled identity, diagnostic classification and reusable reflection influence foundation.
- [x] Pin 2: Standard-only coherent runtime hooks, audible solo delivery, pair integration and solo page controls.
- [x] Pin 3: review every owned diff and focused verification; document source maturity and remaining live gates.

User preapproved design/plan and multiple-agent implementation. Evidence and rulings: `tasks/implementation-2026-09-30/progress.md`. Prior pins below remain historical and do not approve the new changes.

- [x] **0 Contract:** Publish `docs/spec.md` and `docs/plan.md`; lead reviewed and approved the exact interface and constraints.
- [x] **1 Foundation:** State source, isolated fixture, and additive `pending_scope` disclosure for staged ARM/pair/END details are lead approved at source/isolated-fixture level. This does not certify runtime or integration behavior.
- [x] **2 Hooks/UI:** Lead approved at source, isolated-fixture, and rendered-preview level. Lead independently ran `ui_check` and `scope_check` (exit 0), reviewed all changes and desktop/mobile previews, and received PHP lint success for all six routing-owned files. This does not verify installed deployment authentication, live connector behavior, or in-game behavior.
- [x] **3 Package/review gates — development candidate:** Lead approved source/package review. `dist/private_conversation-0.1.0.dwpkg` is 3,514,293 bytes, SHA-256 `58f907cbe44881571226a78c8f7f4e39136c7897710e179f6b29aacc9f89d66a`; archive membership, source checksums, CRC, and schema-4 mutable-state preservation passed. No install, publish, or deployment.

## Review

Final lead verdict: extension-only development candidate approved at source/package level. Stage 0-3 contract, source, focused-fixture, rendered-preview, and package gates passed. Installed deployment authentication, live connector behavior, in-game behavior, and cross-extension ordering remain unverified; this is not runtime certification.

## Operational logging follow-up

- [x] **0 Logging contract:** `docs/logging.md` records the fixed event envelope, no-content policy, rotation bounds, debug expiry, private per-install/effective-user temporary default, and trusted `PCV_LOG_DIR` override; lead approved the contract and sink policy before product edits.
- [x] **1 Logger/state foundation:** Lead approved `server/log.php`, optional persisted state `config_id`, and isolated logger/state fixtures after independent source review and rerun; both fixtures and all four PHP lint checks pass.
- [x] **2 Hook/UI events:** Lead approved the hook/UI/CLI implementation after source review, focused checks, lint, and isolated page-flow regressions covering GET failure, concurrent readback, and unavailable readback.
- [x] **3 Package/review — logging update development candidate:** Lead approved `dist/private_conversation-0.1.1.dwpkg` at source/isolated-fixture/package level after independent verification of exact archive membership/source bytes, checksums, CRC, schema-4 state preservation, and the package check. Size: 3,584,087 bytes; SHA-256: `afa1811daf5b027f75b94f16808e8af1bc7d1b013a7fc58a0b2e5b7330f2b704`. No live install/deployment or runtime certification.

### Logging review

The logging contract, sink policy, and Pins 1-3 are lead approved at source, isolated-fixture, and package level for the `0.1.1` development candidate. The earlier `0.1.0` artifact and approval remain historical and unchanged. This does not certify a live install, server authentication, connector behavior, or in-game behavior.

## Follow-up: picker eligibility (open)

- [x] **Routing/foundation owner:** Implement and fixture-test `pcv_read_eligible_npcs()` with the frozen result shape. Cache only bounded game-presence data by validated playthrough; join snapshot names to exactly one current normalized catalog name and return `core_npc_master.id => canonical name`. Lead approved the source and isolated eligibility/state fixtures; installed CHIM Beta binary equivalence remains unverified.
- [x] **UI owner:** Load current catalog rows and call the shared helper on GET and POST. Render only its current eligible map, distinguish valid empty from missing/stale/unavailable, and disable ARM until two IDs are eligible. END still requires identity and CSRF but bypasses catalog/presence. Lead reviewed the page source and isolated page flow.
- [x] **Routing/UI integration:** At POST, stage only IDs in the helper's current map; on pending enable, revalidate both actors against that eligible Standard input's own raw snapshot. END bypasses actor availability; off scope stays inert. Do not use runtime RefIDs as persistent pair identity or resolve duplicate/missing catalog names. Lead approved source and isolated fixtures; no runtime equivalence is claimed.
- [x] Focused helper, activation, and UI checks pass: eligibility helper fixtures; helper-map rendering; empty/missing/stale copy; fewer-than-two ARM rejection; stale POST reason logging; END without catalog data; pending-activation and rechat-expiry state fixtures.
- [x] Build package `0.1.2`: `dist/private_conversation-0.1.2.dwpkg`, 3,612,956 bytes, SHA-256 `dc336c05902dcf583edb83242c74676244c65ff642ae26c49b3fa44e98ce374a`. Builder verification, direct `verify_package`, and the one-test `package_check.py` pass; schema 4 preserves mutable `state/`.
- [x] Lead package review for `0.1.2`: approved at source/isolated-fixture/package level after independent archive membership/source-byte/checksum/CRC/schema-4 mutable-state verification and `package_check.py` PASS. Preserve `0.1.1` as the approved prior development artifact. No install, publish, or runtime certification.

### Picker UI review

Lead reviewed `server/index.php` and the isolated page-flow scenarios; `tests/ui_check.php` and `tests/page_check.php` pass, as do PHP syntax checks for the controller and both UI tests. This closes the UI source gate. Routing/UI activation integration was later approved at source and isolated-fixture level. Package `0.1.2` was built and approved after builder verification, direct `verify_package`, `package_check.py`, and independent archive verification. Package `0.1.1` is unchanged.

## Follow-up: autonomous presence refresh (package approved; runtime pending)

- [x] Verify the pinned native producer and inspected server command path. No generic server-triggered roster query was found; the fixed `ScriptProxy` has no roster call. Installed ShARMAT does emit active OStim/SexLab scene-state events without player chat, but not a general nearby-and-managed roster.
- [x] Inspect installed CHIM Beta and ShARMAT Alpha game-side sources. CHIM's five-second timer sends cell/location data; later source tracing also found a separate greater-than-eight-second `infonpc_close`/`activity_status_bulk` report. That feed lacks exact per-actor distance/effective sneaking radius and an empty-batch clear, so it does not satisfy picker eligibility; see [docs/server-only-presence-audit.md](../docs/server-only-presence-audit.md). ShARMAT's scene events carry active scene participants; its repeated timer is for touch/grab data. Compiled PEX/DLL equivalence remains unknown.
- [x] Record evidence, the existing ShARMAT scene-event path, and bounded future producer options in [docs/autonomous-presence-verification.md](../docs/autonomous-presence-verification.md).
- [x] User authorized a separate additive game-side companion and page refresh. Routing and lead approved the `ext_pcv_presence` JSON contract; installed mods remain look-only.
- [x] Implement the bounded managed-and-nearby Papyrus publisher source and compile `PCVPresenceAlias.pex` with Caprica 0.3.0 strict checking and warnings-as-errors. Source uses a five-second load settle, location-change refresh, and 15-second timer; it emits empty snapshots and fails closed on overflow or unusable eligible names.
- [x] Build and structurally verify the additive start-game-enabled ESP quest, forced PlayerRef alias, VMAD binding, and SEQ. Mutagen readback and independent raw inspection verified one quest, one forced PlayerRef alias with `PCVPresenceAlias`, and no overrides; ESP 381 bytes, SEQ 4 bytes, PEX 4,834 bytes. Installed CHIM and ShARMAT remain untouched.
- [x] Integrate the server consumer and page refresh at source/isolated-fixture level. Lead approved routing and UI integration after the custom event test plus existing eligibility/state/scope/log and UI/page checks; the page polling JavaScript and PHP flows pass. This is not an in-game runtime or package check.
- [x] Build and review separate server and companion `0.1.3` artifacts. Server `dist/private_conversation-0.1.3.dwpkg`: 3,629,407 bytes, SHA-256 `ce0fe4bb99979c12313a60c2a051fce7cf5bd6d54c064fd52fbccbb3cb4767ee`. Companion `dist/private_conversation-companion-0.1.3.zip`: 5,661 bytes, SHA-256 `4a7d1f47719cfa4e4a94e8eeca51d7336529f477dffb7dfba8fdc483ee318e17`. Lead independently approved archive/source/CRC/schema-4/preservation review. Preserve `0.1.2` unchanged; no install or runtime test.

### Protocol gate checklist

- [x] Confirm the Papyrus `logMessage` event framing, one-way native API, and server event field mapping. The native emits a separate `infonpc` event per log call; source and isolated fixtures verify separate handling before core dialogue, but live ordering remains untested.
- [x] Confirm managed actor enumeration (`findAllAgents()`), Papyrus actor distance, and the configured Standard interior/exterior base radius with sneaking half. Exact compiled-runtime behavior remains unverified.
- [x] Locate Caprica 0.3.0 plus Skyrim flags, Creation Kit, and SSEEdit in the scoped local authoring workspace; do not install tools or write to installed mods.
- [x] Record payload, 15-second cadence, 32-actor overflow rule, empty-report behavior, and identity/timestamp limits in `docs/autonomous-presence-protocol.md`.
- [x] Record the successful strict PEX compile, exact SKSE/CHIM source import paths, and compile-only support import provenance in `companion/README.md`.
- [x] Verify quest/alias/plugin/SEQ structure independently; PEX compilation alone is not a runnable companion.
- [ ] Run manual game acceptance only after both package gates: no-chat automatic roster refresh while standing still; roster updates as managed NPCs enter/leave radius or AI deactivates; remain idle over 45 seconds; reload the save; confirm no unsolicited dialogue.

### Autonomous refresh review

Papyrus source/strict PEX compile, additive quest/alias structure, server/UI source/fixture integration, and both separate `0.1.3` package gates are approved. Manual game acceptance remains unchecked; installed CHIM DLL equivalence and in-game behavior are unverified. No live install, endpoint, or database was queried or changed.

## Server-only background-feed sufficiency audit — source checks complete

- [x] Trace source cadence: CHIM's idle loop emits a report after more than eight seconds without requiring chat, subject to game-loop conditions. This is source evidence only; runtime delivery is unverified.
- [x] Trace native payload and server/UI routes. A report exists, but it lacks the actor distance/effective sneaking radius and an authoritative empty activity batch; CHIM MCM and ShARMAT picker/log refreshes are not server roster endpoints.
- [x] Compare the existing acceptance matrix: idle feed, radius/sneaking, managed-state changes, location/save changes, empty set, delayed/out-of-order events, and browser-only polling. See [docs/server-only-presence-audit.md](../docs/server-only-presence-audit.md).
- [x] Preserve approved artifacts. Server package and companion ZIP hashes remain unchanged; all 13 packaged server source files still match the approved server archive.
- [ ] Manual runtime checks remain unperformed: silent idle beyond 45 seconds; actors crossing the effective Standard radius while sneaking and not sneaking; CHIM AI activation/deactivation; cell/worldspace/save switches; empty managed set; delayed events; and no unsolicited dialogue.

### Audit review

Lead approved the source-level verdict after review of the corrected matrix: the existing no-chat feed is real but insufficient for the exact configured-radius/sneaking picker rule; the server's per-NPC projection does not clear on empty batches, and its future-timestamp freshness behavior is unverified at runtime. All 13 packaged server files and both approved artifact hashes are unchanged. No product or package changes were made for this audit. Installed DLL equivalence and runtime delivery remain unknown.

## Existing background-feed integration — 2026-09-28
- [x] Confirm the extension preprocessing hook runs before CHIM's `infonpc_close` fast-event log/terminate path; confirm the current hook returns without capture and prerequest is too late.
- [x] Read the routing owner's exact shared capture/read helper contract before changing hook/UI callers.
- [x] Add and run red the focused regression test proving `infonpc_close` is captured without suppressing CHIM core logging/termination.
- [x] Implement the approved hook and UI status/copy integration; keep browser GET read-only and distinguish authoritative empty from unknown/stale.
- [x] Document the projected 45-second observation lease, feed limits, and clock assumptions; run focused hook/page checks and PHP lint. Do not rebuild or version packages.

### Review

Lead approved the source and isolated-fixture gate. Passing normal-PHP checks: `php tests/background_presence_check.php`, `php tests/background_presence_hook_check.php`, `php tests/scope_check.php`, `php tests/page_check.php`, `php tests/state_check.php`, and `php tests/ui_check.php`. The legacy eligibility and autonomous-presence fixtures pass with `php -n -d extension=posix tests/eligibility_check.php` and `php -n -d extension=posix tests/autonomous_presence_check.php`; plain `php -n` omitted POSIX, and no product workaround was added. Scope was three server files (`state.php`, `preprocessing.php`, `index.php`), two new tests, and four updated existing tests, plus documentation/task/lesson updates. Companion and historical packages remain unchanged; no live install, runtime test, or release-pin advance occurred. Lead approval covers source and isolated fixtures only, not runtime behavior.

## Solo reflection UI slice — 2026-09-30

- [x] Confirm the owned UI files and focused tests match the saved implementation baseline.
- [x] Add red PHP tests for backward-compatible pair parsing, authoritative solo normalization, and one-actor rendering/staging.
- [x] Add red browser-harness checks for toggle labels/disablement, eligible B restoration, polling draft preservation, and identity-change clearing.
- [x] Implement only `index.php`, `assets/ui-refresh.js`, and owned UI tests; change CSS or preview fixture only if needed.
- [x] Run focused PHP and Node checks, syntax-check changed PHP, inspect assigned-file diffs against baseline, and write `tasks/implementation-2026-09-30/ui-report.md`.

### Review

Lead accepted the UI source and focused PHP/Node fixtures; the browser harness does not establish rendered browser or game behavior. Evidence: tasks/implementation-2026-09-30/ui-report.md.

## Pin 2A runtime adapter — 2026-09-30
- [x] Add early and late effective-mode guards before scope, presence, profile, and context mutations.
- [x] Implement solo A-only and pair A/B request constraints, strict-listener clamp, and request-local tight rechat.
- [x] Register only the exact last current-request native output with unambiguous fields and bounded private evidence.
- [x] Gate Mind Poisoning reflection on genuine correlated acknowledgement and fresh scope/config/identity validation.
- [x] Add same-repo hook-order and routing fixture checks; run relevant checks.
- [x] Complete cross-plugin exact-output/ACK fixtures with the registry owner.

Review: Lead accepted runtime routing and registry integration after inspecting call paths, returned defects and focused outputs. Final independently rerun registry fixture passed after dependency-load failure coverage. Source pins are complete; no release version, archive, installation or runtime certification advanced. See tasks/implementation-2026-09-30/final-review.md.


## Focused bug run — 2026-09-30

- [x] Inspect runtime/UI and reflection/influence boundaries independently with their existing coding owners; lead reviews state/eligibility/log boundaries.
- [x] Reproduce confirmed defects before minimal owner fixes; review every changed diff and affected callers.
- [x] Run only checks answering remaining risks, review outputs and document unresolved/live limitations.

Lead review complete: one exact-ACK normalization defect fixed and verified through red/green and an independent registry rerun; no additional confirmed defect. See tasks/implementation-2026-09-30/bug-run-review.md. No package, version, installation or live-state changes.


## Drama-llama visual credit — 2026-09-30

- [x] Inspect Mind Poisoning's emo llama reference and current PCV artwork; use built-in image editing to replace the horse emblem on the hanging banner with an emo llama portrait, removing the earlier cameo and preserving the inn scene.
- [x] Add `Part of the World of Drama-llama` to the current page and static preview; update image alternative text.
- [x] Review assigned diffs/render check and inspect the refreshed browser preview; preserve manifests, packages and runtime behavior.

Lead review complete: source/renderer checks and direct browser visual review passed. See tasks/implementation-2026-09-30/drama-llama-visual-review.md. No runtime or package changes.

## World of Drama-Llama release — 2026-09-30

- [x] Confirm explicit user authorization, destination and independent file ownership.
- [x] Prepare PCV 0.1.4 and compatible MP 0.1.12 candidate packages and metadata.
- [x] Write and review the collection README and detailed PCV operating/developer guide.
- [x] Review intended changes, clean-source deterministic packages and required evidence.
- [x] Commit, push and publish verified versioned assets, then advance main and verify public manifests.

Review and verification are recorded in release-v0.1.4-plan.md and the final publication report. Installed/game/provider behavior remains outside this release task.

Review complete: two clean builds, exact nested ACK fixture and all eight downloaded release assets passed. Both PRE-ALPHA releases and public source/manifests verified. See the collection tasks/world-of-drama-llama-publication-2026-09-30.md. No live gameplay claim.

## Thorough operational logging - 2026-09-30

- [x] Settle contract and exclusive file ownership.
- [x] Implement and review logger/reader and independent instrumentation.
- [x] Implement protected viewer/export and client refresh diagnostics after API gate.
- [x] Verify focused failures, mirror accepted source, update documentation and final review.

### Pin 2 UI implementation checklist

- [x] Add a standalone diagnostics route with exact loopback/server-user access checks and session CSRF, before CHIM dependency loading.
- [x] Add bounded filtered read/export rendering and fixed-code, throttled browser refresh reports.
- [x] Add focused HTTP and refresh tests for access, CSRF, sanitization, throttling, and unchanged scene controls.
- [x] Run only the focused checks and PHP lint; record outputs and runtime limits in the owned review.

Plan and evidence: logging-improvements-plan.md. No release or installed-runtime certification advances.

### Pin 2 UI review

The protected viewer/export and fixed-code refresh reporter pass the focused HTTP, PHP UI, and Node refresh checks. The diagnostic route runs before CHIM dependency loading; access, CSRF, invalid input, limited history, current-request write status, and safe export behavior are covered. See tasks/implementation-2026-09-30/logging/ui-review.md. Mirror and release work remain unadvanced pending lead review.

### Logging handoff review

Lead accepted logger/reader, instrumentation and dependent UI after returning defects to their original owners. Focused checks and final fixture isolation passed; 21 accepted runtime/test/build files match the controlled repository mirror by SHA256. Guides and task evidence accompany the source. Mind Poisoning product files, installed CHIM, versions and published archives remain unchanged. Full judgment and limits: tasks/implementation-2026-09-30/logging/final-review.md. Separate MP prompt: tasks/mind-poisoning-logging-prompt.md.

## Logging integration bug run - 2026-09-30

- [x] Inspect current diagnostics and their routing/presence/reflection/UI boundaries with exclusive original owners.
- [x] Reproduce confirmed defects, return minimal fixes to their owners and review focused evidence.
- [x] Complete current-run diff/scope/mirror checks and record limitations in the lead report.

Plan: tasks/logging-bug-run-2026-09-30.md. No installed or release changes.

Review: malformed-refresh draft loss, FIFO lock blocking and optional-observer correlation were reproduced and fixed. Lead returned the missing fresh-ACK binding to the same logger owner; the final real in-memory ACK boundary check passes. Focused Node (9/9), logger and registry checks pass. Exactly six current-run product/test files match source and repository mirror by SHA256; manifest/release pin unchanged. Limits and a narrow externally removed-state logging gap are recorded in tasks/implementation-2026-09-30/logging-bug-run/final-review.md.

## Mind Poisoning API check - 2026-09-30

- [x] Inspect current documented evaluator/observer contract and PCV callers.
- [x] Verify five evaluator-to-importer cases and PCV fresh-ACK registry behavior with existing isolated checks.
- [x] Record compatibility and source/publication/runtime limits in tasks/mp-api-check-2026-09-30.md.

Review: current PCV development source already uses the new observer API. Both focused commands exited 0. No product, installed environment, release or collaborator edits were made.

## Private Conversation 0.1.5 publication

- [x] Confirm PCV-only authorization and isolate reviewed source from separate MP publication.
- [x] Prepare and review PRE-ALPHA metadata, guides and explicit package expectations.
- [x] Verify focused release gates and deterministic clean-source artifacts; commit and tag.
- [x] Verify downloaded draft assets, publish before updating main and record public evidence.

Plan: tasks/release-v0.1.5-plan.md. No installation or gameplay certification is claimed.
Review: 0.1.5 PRE-ALPHA published after focused checks, clean commit/tag exports and exact draft/public download equality. Public hub and PCV manifest now point at 0.1.5; separately published MP 0.1.13 remains unchanged. Source tag is immutable; tasks/release-v0.1.5-evidence.md and package review retain hashes, gates and runtime limits.

## Private Conversation 0.1.6 publication

- [x] Review earlier solo registration, scoped missing-ACK diagnostics and strict Mind Poisoning API v1 compatibility.
- [x] Preserve published logging revision 2; document wire limits and own-test cleanup.
- [x] Establish independent deployment identity and canonical source line endings.
- [x] Verify clean exports/packages and downloaded drafts; publish PRE-ALPHA before advancing main.

Review: release-v0.1.6-evidence.md records matched MP 0.1.14/PCV 0.1.6 sources, focused fixtures, exact package hashes, public asset checks and migration. Registration remains after output flush, so early ACK recovery and live integration remain unproven. No installed CHIM, modlist or live data changes.

## Maintenance - 2026-10-01

- [x] Narrow private-scene routing and provide immediate END.
- [x] Make unmatched ACK diagnostics cheap; contain optional module failures; assess delivery race.
- [x] Protect runtime state from HTTP in all package formats, with isolated HTTP evidence.
- [x] Review owner diffs/checks and cross-task failure paths; document behavior/limits.
- [x] Clearly label rejected build and legacy authoring folder without deletion.

Plan: tasks/maintenance-2026-10-01/plan.md. Source-only development; no publication, installation or pin advancement authorized in this maintenance task.

Review: tasks/maintenance-2026-10-01/final-review.md records owner RED/GREEN gates, lead corrections, caller/failure review and protected-file comparison. Accepted for source integration only; early ACK recovery and live installation/gameplay remain unverified. Existing version pins and published assets were not advanced.

## Early-ACK handoff investigation - 2026-10-01

- [x] Trace native delivery, ACK ingestion and reusable exact evidence.
- [x] Verify Mind Poisoning API and captured-context requirements.
- [x] Review concurrency, expiry, END, replay and crash behavior.
- [x] Reconcile evidence and report extension-only feasibility and verification gates.

Plan: tasks/ack-handoff-investigation-2026-10-01/plan.md. Investigation only; existing source changes are preserved.

Review: tasks/ack-handoff-investigation-2026-10-01/final-report.md records the PCV-only persisted-native-ACK plus bounded private receipt design, including the stale ACK-header counterexample, both arrival orders, once-only claims, unresolved-registration capacity and crash limits. No mandatory core/Papyrus/MP code change demonstrated; runtime recovery remains unverified and unimplemented. Product/protected-file hashes unchanged.

## Early-ACK fix implementation — 2026-10-01

- [x] Reproduce early ACK loss and implement the reviewed bounded receipt/dual reconciliation.
- [x] Verify exact MP v1 integration, epoch/freshness/duplicate/capacity/failure guards.
- [x] Verify isolated SQL/shutdown bootstrap where available; label remaining runtime limits.
- [x] Review all diffs, affected package/docs gates, protected files and unchanged pins.

Plan: tasks/ack-handoff-fix-2026-10-01/plan.md. No installation, publication or collaborator edits.

Review: tasks/ack-handoff-fix-2026-10-01/final-review.md accepts extension-only source integration after actual MP evaluator fixtures, ten disposable PostgreSQL reader cases, four production-hook shutdown scenarios and affected logger/package gates. Lead returned defects to the same owners and reviewed final output. Legacy v1 direct compatibility, receipt expiry/capacity and crash/ambient-transaction limits are explicit. All 52 protected files and pins remain unchanged. Full installed CHIM/provider/Skyrim behavior remains unverified.

## ACK recovery bug run — 2026-10-01

- [x] Independently audit claim/effect, receipt/SQL and actual hook/bootstrap/diagnostic boundaries.
- [x] Reproduce material suspected defects with the smallest meaningful checks.
- [x] Review confirmed defects, proposed minimal fixes and reproduction output with the original owners.
- [x] Verify current-task scope, protected files and unchanged pins; record final judgment and limits.

Plan: tasks/ack-bug-run-2026-10-01/plan.md. Preserve all accepted work; no installed, collaborator or release changes.

Review: tasks/ack-bug-run-2026-10-01/final-review.md reports two confirmed P2 defects: an early receipt can expire before claim yet reach model work, and a delayed stale ACK can prune newer valid receipt evidence. Two focused regressions remain intentionally RED against unchanged product source. Cross-request unmatched-ACK tracing is a separate documented privacy limitation. Lead reviewed each owner finding, source path and actual output. All baseline/protected files and pins are unchanged; no live CHIM/provider/Skyrim proof or product fix is claimed.

## Two ACK bug fixes — 2026-10-01

- [x] Fix TTL admission at atomic claim without limiting already claimed providers.
- [x] Reject stale receipt writers before they can prune newer valid evidence.
- [x] Verify the two regressions and directly affected public-hook/direct-ACK/package behavior.
- [x] Review independent findings, every current diff and protected-file/pin evidence.

Plan: tasks/ack-bug-fix-2026-10-01/plan.md. Product fixes only; no installation, collaborator or release changes.

Review: tasks/ack-bug-fix-2026-10-01/final-review.md accepts both minimal fixes after targeted expiry/timestamp and stale-admission regressions, existing evaluator/direct/hook checks, isolated PostgreSQL shutdown cases and package/syntax gates. The lead reviewed all current-task diffs, returned fixture corrections to the same owner and examined both independent reports and actual verification output. Exactly two runtime files and three tests changed; 52 protected files and pins are unchanged. Live CHIM/provider/Skyrim behavior remains unverified.

## Publish Private Conversation 0.1.7

- [x] Prepare and review metadata, intended source inventory and PCV-only hub route.
- [x] Commit scoped source and verify immutable exports/reproducible packages.
- [x] Verify draft assets, publish, then advance update manifests.
- [x] Verify public releases/refs/downloads and record the review.

Plan: tasks/release-0.1.7/plan.md. User authorized commit, push and publication; Mind Poisoning stays separate and installed environments remain untouched.

Review: tasks/release-0.1.7/publication-evidence.md records 0.1.7 PRE-ALPHA publication in the dedicated repository and CHIM-Plugins hub. Lead reviewed owner diffs, source/packaging gates, exact hub subtree identity and downloaded assets before publication. Both main branches advanced afterward without force. Mind Poisoning root payload and all 52 protected authoring files are unchanged; installed CHIM/provider/Skyrim behavior remains unverified.

## Critique follow-up — 2026-10-01

- [x] Fix unclaimed solo registration liveness while preserving claimed-effect safety.
- [x] Move default runtime state outside the webroot with safe legacy handling.
- [x] Improve bounded logging contention/fallback and END event semantics.
- [x] Add only useful CHIM skill lessons and concise operator guidance.
- [x] Review all changes, meaningful checks, protected files and runtime limits.

Plan: tasks/critique-followup-2026-10-01/plan.md. No installation, publication, Mind Poisoning changes or pin advancement.

Review: tasks/critique-followup-2026-10-01/final-review.md accepts the 60-second unclaimed lease, private-state migration, bounded contention fallback and accurate END event after focused regressions, final shared-module integration, isolated HTTP checks and independent source review. The CHIM skill received three narrow additions. Manual operator checks remain unrun; source fixes are unreleased and all 52 protected files and pins are unchanged.

## Publish Private Conversation 0.1.8

- [x] Prepare reviewed release metadata and scoped source commit.
- [x] Verify clean exports, deterministic assets and PCV-only hub synchronization.
- [x] Verify draft downloads, publish, then advance update manifests.
- [x] Verify public state and record final evidence.

Plan: tasks/release-0.1.8/plan.md. User authorized commit, push and publish Private Conversation only; installed environments remain unchanged.

Review: tasks/release-0.1.8/publication-evidence.md records the 0.1.8 PRE-ALPHA release and hub bridge. Clean-source and clean-tag package gates passed; both draft and fresh public downloads matched exact bytes. The hub tagged snapshot equals canonical source, both update branches advanced only after publication, and final public refs/manifests and all 52 protected hashes were verified. Historical tags/assets and unrelated dirty files remain intact. Installed CHIM/provider/Skyrim behavior remains unverified.

## MO2 packaging warning investigation — 2026-10-08

- [x] Inspect current package, public CHIM examples and MO2 content/metadata checks.
- [x] Review native CHIM sync discovery and distinguish it from MO2 warnings.
- [x] Respect online-only scope and record the smallest source-supported packaging remedy.

Plan: tasks/mo2-warning-check-2026-10-08/plan.md. Review: tasks/mo2-warning-check-2026-10-08/final-review.md. Root meta.ini with validated=true is the candidate; unchanged DWPkg and no FOMOD/game payload required. MO2 UI/install/update and actual CHIM sync are unverified in this investigation. No product changes or publication. tasks/lessons.md records the checker-tracing correction.
## MO2 metadata fix — 2026-10-08

- [x] Implement minimal deterministic metadata and targeted package regression.
- [x] Clarify installation instructions and preserve documented verification limits.
- [x] Independently verify resulting package, review all diffs and unchanged runtime/pins.

Plan: tasks/mo2-metadata-fix-2026-10-08/plan.md. Local implementation only; no publication or installed-environment changes.
Review: tasks/mo2-metadata-fix-2026-10-08/final-review.md accepts the minimal metadata wrapper and corrected install instructions after RED/GREEN, four package checks, reproducible builds, independent artifact inspection and lead review. All runtime files/pins and prior assets are unchanged. MO2 UI/install/update and native/game sync remain unverified; nothing was committed or published.

## Publish Private Conversation 0.1.17 — 2026-10-09

- [x] Prepare/review 0.1.17 source metadata and PCV-only hub changes.
- [x] Commit scoped source, verify immutable tag/reproducible packages.
- [x] Verify draft assets, publish, then advance mutable update refs.
- [x] Verify public downloads/refs/hub and record final judgment.

Plan: tasks/release-0.1.17/plan.md. User authorized commit, push and publication; no installed changes or separate Mind Poisoning work.
Review: tasks/release-0.1.17/publication-evidence.md accepts the published 0.1.17 PRE-ALPHA release, exact public asset bytes, update manifest and tagged hub snapshot. Concurrent MP 0.1.19 work was preserved. Package proof is not native MO2/sync/gameplay proof; no installed environments were changed.

## PCV diagnostic clarity — 2026-10-15

- [x] Correct last-turn UI claims with focused render verification.
- [x] Clarify diagnostic boundaries and prepare separate core/MP handoff prompts.
- [x] Review all diffs, checks and scope preservation.

Plan: tasks/diagnostic-clarity-2026-10-15/plan.md. Live distro remains stopped; only the test distro is authorized for checks. No publication or installation.

Review: tasks/diagnostic-clarity-2026-10-15/final-review.md accepts the local diagnostic wording fix, explicit test-distro render PASS, four-case subject probe and separate handoff prompts. No publication or core/MP implementation. Gaming VHD timestamp change remains unattributed; final explicit test left gaming stopped and its later timestamp stable.

## PCV working-tree ALPHA assessment and END acceptance docs — 2026-10-15

- [x] Capture pre-product-edit hashes and current shared diffs.
- [x] Scene owner: verify disable-failure handling for direct END, solo wrap-up, and pair/group wrap-up with an isolated test-distro fixture and successful/no-scene controls.
- [x] Update README overview, compatible manifest description, and operator acceptance evidence/limits.
- [x] Run bounded Windows-only JSON/link/diff checks; no WSL/runtime command from the documentation owner.
- [x] Complete final review after lead conclusion.

Plan: tasks/alpha-end-2026-10-15/plan.md. Current working-tree ALPHA assessment only; published 0.1.17 remains PRE-ALPHA. No packaging, install, commit, or publication.

Review: lead accepted after independent aggregate review. The scene owner's RED/GREEN hook fixture and existing END-command fixture passed in the explicitly asserted test distro; the hook test stubs stage results and is not a real storage-fault or live-game check. Manifest JSON and unchanged fields, new Markdown paths/fragments, tracked diff whitespace, and baseline PCV server hashes passed Windows-only checks. See tasks/alpha-end-2026-10-15/final-review.md.

## Private Conversation 0.1.18 ALPHA source metadata and release docs — 2026-10-15

- [x] Capture pre-edit hashes for the authorized release files and confirm the explicit source staging allowlist.
- [x] Update current README/install version references and manifest version/ALPHA description; preserve 0.1.17 PRE-ALPHA history and manifest compatibility/channel fields.
- [x] Add 0.1.18 ALPHA distribution notes with accurate END behavior, evidence limits, single-source install guidance, and no fabricated hashes.
- [x] Run bounded Windows-only JSON/link/name/diff/whitespace checks; write source report and hand off allowlist.
- [x] Build owner: candidate package and focused final-tree checks; lead: commit the explicit source allowlist.
- [x] Build owner: clean committed-source rebuild and exact package hashes; lead: immutable tag push, draft asset download checks, then publish verified assets.
- [x] Hub owner: PCV-only canonical main/hub snapshot and pointers after publication; lead: verify public refs/downloads.
- [x] Add publication evidence separately after public verification; do not put it in the initial source commit or invent checksums before actual builder output.

Plan: tasks/release-0.1.18/plan.md. Release operations remain lead-owned; no package/install/commit/tag/push/publication by this metadata owner.

Review: tasks/release-0.1.18/publication-evidence.md records the published ALPHA, immutable source/tag identity, exact verified package/download outcome, preserved 0.1.17 assets, and PCV-only hub snapshot. All authorized gates are complete; package/fixture evidence does not establish live 0.1.18 gameplay, playback, universal privacy, or every installation route.

## Private Conversation 0.1.18+solo-validationpatch bounded beta checks — 2026-10-16

- [x] Write the ordered plan distinguishing immutable public 0.1.18 from the unpublished validation candidate.
- [x] Inventory source/release identity, isolated test environment, and native-client boundary.
- [x] Scene owner: complete the scope.php action fix with RED/GREEN and lint; lead approved Gate 1.
- [x] Build the private candidate and import through the actual package API; verify all 20 installed files.
- [x] Exercise actual direct END immutable-replacement failure, recovery, and ordinary routing. Caller fixture passes with stubbed stage outcomes.
- [x] Close Gate 2 with the lead. The bounded UI GET still failed before deletion on missing public.database_versioning; package removal/reimport remains NOTRUN, with no POST or bypass.
- [ ] Exercise actual storage failure through solo/group wrap generation and full CHIM dispatch; current caller fixture stubs the state result.
- [x] Verify the exact MP 0.1.20 tag/export provenance and private DB connector identity.
- [x] Run reflection attempt 03 and preserve its outputs. Result: fixture assertion failed with sentinel_mismatch; static review attributes it to the omitted core chat helper include, so no product defect is inferred.
- [x] Prepare a fail-closed cleanup proposal for the exact attempt-03 synthetic profile/NPC rows, fixture-created eventlog/speech tables, and matching PCV state/receipt; no cleanup has run.
- [ ] After the reflection owner fixes the fixture and root resolves the automatic-review conflict, re-enter only the explicit test distro, verify all exact preconditions, and perform the authorized synthetic cleanup. Stop if any identity, count, config, receipt, or history check differs.
- [ ] Run one corrected reflection integration attempt after the exclusive window opens; preserve exact command, exit, stdout/stderr, and structured outcome.
- [ ] Reassess native/client boundary only if lead identifies a decision-changing need. MO2/client, installed game, provider, and live CHIM remain NOTRUN.
- [x] Lead review accepted; see tasks/beta-checks-2026-10-16/lead-review.md.

Plan and ledger: tasks/beta-checks-2026-10-16/plan.md and progress.md. Gate 1 and Gate 2 are closed; Gate 3 is pending corrected fixture plus runtime authorization. Published 0.1.18 and canonical core/MP sources remain unchanged.
### Final bounded runtime update (2026-10-16; supersedes the earlier pending Gate 3 bullets above)

- [x] Gate 1 action fix and Gate 2 package import/direct END evidence passed and were lead-closed.
- [x] Gate 3 production connector identity passed; the exact attempt-03 synthetic state/receipt and DB rows were removed by the approved production-helper + guarded transaction cleanup (`tasks/beta-checks-2026-10-16/reflection-evidence/attempt03-cleanup-receipt.md`).
- [x] Attempt 04 observed the actual MP relationship commit; its full fixture exited 1 because its history assertion expected pre-write state, while MP stores post-write state with the relationship provenance marker. The bounded continuation on the same committed data passed post-write history/ledger/affinity checks, consumed the registry entry, matched the present native ACK row, and returned evaluator `claim_taken`, made no model call or DB change, and staged state off. This is not fresh-receipt or public-hook replay proof; see `attempt04-continuation-result.json`.
- [x] Stop only the owned PostgreSQL cluster and foreground hold; the final Windows-only WSL status query returned no running distros. Attempt-04 DB/history/logs were preserved; no post-continuation cleanup.
- [x] Lead review accepted; see tasks/beta-checks-2026-10-16/lead-review.md. Corrected full fixture lint is NOTRUN because the test distro was already stopped; no re-entry solely for lint.
- [ ] Remaining NOTRUN: exact-build installed pair/removal and package reimport, native timeout/cancellation recovery, full CHIM solo/group wrap dispatcher under real storage failure, fresh-receipt/public-hook replay, native MO2/client, installed game, provider, and live CHIM. The complete beta gate remains NOT READY until the installed-pair/removal and native recovery checks pass.

Evidence: `tasks/beta-checks-2026-10-16/progress.md`, `environment.md`, and `reflection-evidence/attempt04-runtime-shutdown-receipt.md`.

## PCV bounded beta completion - 2026-10-16

- [x] Write the ordered plan and wait for root confirmation before any distro/runtime entry.
- [x] Inspect package install/removal callers and core schema/bootstrap locally; record the source-derived bootstrap proposal and assertions in `tasks/beta-finish-2026-10-16/install-report.md`. Full-core runtime verification remains gated.
- [x] In the released short window, build the fresh private core/DB environment and import the exact candidate through the supported API; retain connector identity, 20-file byte-match, and off-state receipts.
- [x] Hand off the corrected reflection fixture environment; after fixture/lead gate, run one corrected fixture and preserve the original output/exit receipts. Lead accepted the run; exact limits remain in the reflection report.
- [ ] Verify exact-build Standard-pair flow, END/ordinary routing, and supported package removal using actual callers in a separate fully initialized scratch environment.
- [ ] Reflection owner: fresh public-ACK scheduling seam. Native timeout/cancellation recovery only if an exact safe client seam exists; otherwise record NOTRUN.
- [x] Stop only owned processes, preserve synthetic DB/evidence, update environment/results, and request final lead review. The delayed Windows-only status query confirmed the test distro Stopped; see `install-evidence/phase1/shutdown-summary.md`.

Plan and setup proposal: `tasks/beta-finish-2026-10-16/plan.md` and `install-report.md`; environment status: `tasks/beta-finish-2026-10-16/environment.md`. Phase one is complete and its test distro is Stopped.

### Short-window update

- [x] Root released only the fresh minimal fixture setup/import window; Windows-only WSL/VHD preflight is recorded in `tasks/beta-finish-2026-10-16/install-evidence/preflight.md`.
- [x] Create the new nonce-isolated source and private DB; apply only eight pinned-source DDL tables and one synthetic player row; verify both actual core connectors use the exact private DB/socket/role.
- [x] Import the unchanged candidate through the actual package API, verify all 20 installed bytes, and initialize/read production off state; preserve the old a9d47c2e attempt untouched.
- [x] Send exact readiness to root and the reflection owner; wait for and receive lead approval before the one corrected fixture run.
- [x] Stop only owned processes and verify the test distro is Stopped. Full-core/provider/pair/wrap/removal/public-ACK/native work remains outside this short window and needs a separate gate.

### Phase-one closeout / next-window preparation

- [x] Lead accepted the corrected reflection fixture (lint exit 0, one run exit 0); raw output and state receipts are under `tasks/beta-finish-2026-10-16/reflection-evidence/`.
- [x] Preserve the fresh synthetic DB, private source/state, and receipts; stop only the recorded PHP/PG/hold helpers. After a 16-second shutdown delay, the Windows-only WSL query returned the test distro Stopped. VHD size/mtime are metadata only, not byte-preservation proof.
- [ ] Prepare and lead-review a source-derived full-core/bootstrap + actual pair/END/ordinary/wrap/removal harness in Windows-only static work. Reflection owns the public ACK SSE provider/driver; scene owner reviews PCV route assertions. Do not enter WSL until root opens a new runtime gate.

### Full-core harness preparation (2026-10-16; no runtime gate yet)

- [x] Review production callers and correct the instruction attribution chain: transport prefix is stripped by CHIM before persistence.
- [ ] Add sanitized read-only CLI checkpoints for PCV state/receipt/registry, exact native ACK tuple, hashed synthetic relationship/history state, and correlated duplicate `claim_taken` event.
- [ ] Freeze checkpoint schema with reflection owner; keep provider request inspection in memory and emit only safe booleans/hashes.
- [ ] Record source-derived full-core schema/updater, loopback connector, no-egress namespace, PHP worker overlap, TTS/background-worker guards, and actual HTTP route sequence.
- [ ] Obtain scene-owner and lead static review. No runtime window is currently open; do not enter/start the test distro until root opens a new gate.

Plan: `tasks/beta-finish-2026-10-16/install-evidence/fullcore-harness-plan.md`.

### Static closeout (2026-10-16)

- [x] Match the selected cached core schema/bootstrap source files against the exact `cf5030f` tree; inventory and limits are in `tasks/beta-finish-2026-10-16/install-evidence/fullcore-source-provenance.md`.
- [ ] Freeze the full-core checkpoint interface. The draft `post_wrap` check binds to the first pair's config UUID, but the driver ends that scene and creates a new pending pair before `wrap up:`; add a fail-closed pending-config capture before wrap in a later approved window.
- [ ] Build the full-core schema/import/updater runner and perform the approved exact-build pair, UI END/ordinary, wrap, supported removal, and public-ACK gates. None ran in this static closeout; no WSL/runtime window was entered.
- [ ] Native timeout recovery remains separate and NOTRUN unless a safe native client seam is approved.

Full-core beta remains NOT READY. The controlled-ALPHA candidate decision and accepted phase-one import/fixture are separate and unchanged.
## Private Conversation 0.1.19 ALPHA release documentation - 2026-10-16

- [x] Describe the solo target fix, underscore-compatible diagnostic writer/reader, and additive flat Plugin Manager archive.
- [x] Document the actual Server Plugins refresh/install/update/Plugin Page flow, distinguish repository-slug and legacy paths, and retain one-source/archive-wrapper guidance.
- [x] Explain loaded MP API compatibility for the released 0.1.21 repo-slug path and retain the known 0.1.16 compatibility without making either a hard requirement.
- [x] Keep clean helper evidence tied to the local 0.1.18 validation candidate; do not link uncommitted beta task artifacts or imply full 0.1.19 runtime proof.
- [x] Correct the operator checklist to distinguish disposable acceptance from the separately authorized, backed-up live ALPHA test.
- [x] Run final scoped JSON, link, LF/newline, diff-whitespace and SHA-256 checks; report exact hashes to the lead.
- [x] Builder: create and verify the candidate assets and record actual member/hash output.
- [x] Lead: review the source allowlist, commit/tag/publish the ALPHA release, verify fresh public assets and record publication evidence.
- [ ] Full HTTP pair/END/wrap/removal, public ACK scheduling, native recovery, and gameplay remain NOT RUN for 0.1.19; beta certification remains pending.

Plan and source assessment: `tasks/release-0.1.19/plan.md` and `tasks/release-0.1.19/source-report.md`. Publication is complete; final verification is in tasks/release-0.1.19/publication-evidence.md.


### Final release review

Source/docs and the PCV-only hub snapshot are accepted. The focused four package checks, 20-file payload delta, independent 16-assert archive review, clean committed-source build, tag, draft/public asset comparisons, publication, and canonical main/hub advancement are complete; see tasks/release-0.1.19/publication-evidence.md. The public ALPHA remains distinct from beta certification: exact-build full HTTP pair/END/wrap/removal, fresh public ACK scheduling, native recovery, and gameplay remain NOT RUN.


## Private Conversation 0.1.20 ALPHA release preparation - 2026-10-16

- [x] Read the required Ponytail, CHIM release, and prerelease workflow instructions plus the 0.1.18/0.1.19 source, package, publication, and hub receipts.
- [x] Record the current PCV and hub remotes, refs, release trees, untracked protected evidence, and accepted duplicate-copy ownership design in tasks/release-0.1.20/plan.md.
- [x] Open the exclusive test-only lease and record registered distro names/status, test/live VHD metadata, WSL_DISTRO_NAME, PHP version, uid, temp path, and mounted source path. The live distro was not entered; the final Windows-only postcheck found all WSL distros stopped. The live VHD size and timestamp remain metadata only, not a content hash.
- [x] Capture solo RED before the scope fix and solo GREEN afterward. Raw GREEN streams and the reported RED marker are in tasks/release-0.1.20/runtime-evidence.
- [x] Review the accepted solo and duplicate-copy diffs and run the bounded test-distro fixtures. Solo action checks and duplicate owner/state/HTTP refusal gates passed in both required path/load-order configurations.
- [x] Run the bounded guard regression and final syntax/turn-hook checks. Page, scope, and postrequest terminal fixtures passed; the regression runner stopped at the ACK shutdown fixture's explicit missing disposable PostgreSQL precondition before connecting. The final command passed turn_hooks_check.php and syntax for 11 touched product PHP files plus the ACK fixture. ACK shutdown behavior remains NOTRUN, and one directory_unavailable logger warning remains unattributed.
- [x] Finish README/distribution notes and manifest version for ALPHA 0.1.20 while preserving the schema/channel contract and compatibility reference. Document the limited solo-helper proof, duplicate recovery, state-migration limit, and unsupported multiple unguarded-old-copy case.
- [x] Add only server/installation_guard.php to the package runtime allowlist and update exact package member/count assertions to 21 server files.
- [x] Run py -3 tests/package_check.py (4 tests, exit 0) and build the task-owned working-tree candidate under tasks/release-0.1.20/package-evidence/candidate. The candidate is not a clean committed-source release build.
- [x] Independently inventory asset members, source-byte equality, MO2 inner-DWPkg equality, and all four SHA256SUMS entries; see package-evidence/candidate-inventory.stdout.txt.
- [x] Prepare the exact source staging allowlist and hash manifest, run git diff --check, and record a review section. Do not stage before root accepts the source gate.
- [x] Stage the explicit reviewed source allowlist, pass the cached whitespace gate, create the accepted source commit and annotated private_conversation-v0.1.20 tag, rebuild from a clean export, and compare all five assets byte-for-byte.
- [x] Publish the normal-flag ALPHA release, verify all five anonymous public downloads, advance canonical main and the PCV-only hub non-force, and independently verify the exact subtree and protected paths.

### Review

Solo action behavior and duplicate owner election/inactive HTTP refusal passed their bounded fixtures. Package checks passed; the exact source commit was clean-built, tagged, published as a normal-flag ALPHA release, and all five anonymous public downloads matched the clean build. Canonical main and the PCV-only hub mirror advanced non-force; independent review proved 356 exact PCV path/mode/blob entries, three authorized shared-doc edits, and 239 protected paths unchanged. The ACK shutdown behavior remains NOTRUN because no disposable PostgreSQL target was configured; no connection was made. One postterminal logger directory_unavailable warning remains unattributed. Full CHIM bootstrap/schema refresh, live install/provider/database operation, public ACK scheduling, native recovery, client sync, and Skyrim gameplay remain unverified. The release is ALPHA, not beta or stable certification. CHIM core, Mind Poisoning, live installation, and game data remain outside this change. See tasks/release-0.1.20/publication-evidence/final-publication-receipt.md.

## Reader-first README refresh (2026-10-16)

- [x] Preserve the current ALPHA identity, existing art, release/download URLs, and safety boundaries; inspect the README and documentation map.
- [x] Rewrite the README around quickstart, mode/capability map, examples/results, and current limits; check workflow claims against the player guide and keep optional Mind Poisoning integration separate.
- [x] Complete source-backed review of the player guide and reader-first README; run focused Markdown link, line-ending, and whitespace checks.
- [x] Prepare the full replacement body for the existing 0.1.20 GitHub release; after lead review, apply the reader-first intro, guide/README links, already-installed quickstart, and End now reminder.
- [x] Push canonical documentation commit b6f0e82877038746497719d12952f51253fb59e5 and verify the public README and player-guide blobs against it.
- [x] Mirror only the two PCV documents and one PCV link line to CHIM-Plugins; push non-force and verify the public hub commit and unchanged protected trees.

### Review

The documentation refresh is published. Canonical commit b6f0e82877038746497719d12952f51253fb59e5 is public, and the current 0.1.20 release body matches the reviewed body SHA-256 f43a584592cd504eff14af95c07ea4a7e7f2aeb489007fc571440f9fd6be4b5f. The original body-equals-tag-note evidence refers to initial publication; it is not a claim about the updated body. The PCV-only hub documentation mirror is public at 84dbe4f5c022764372ff23fe65a6b38be229ddf0. The 0.1.20 source tag, five assets, release flags, product code, CHIM core, and Mind Poisoning were not changed by this follow-up. No new runtime or gameplay proof was produced. See [the documentation publication receipt](player-docs-2026-10-16/docs-publication-receipt.md).

## Private Conversation 0.1.21 BETA evidence and operator acceptance update - 2026-10-17

- [x] Keep this documentation-only task separate from CHIM core, SHARMAT, Mind Poisoning, installation, and live-server work; preserve immutable 0.1.20 source/package/release artifacts.
- [x] Record bounded 0.1.20 runtime/log evidence and direct operator confirmations in `tasks/beta-2026-10-17/acceptance-evidence.md`; do not include raw dialogue, private prompts, credentials, or unsupported exact timing/removal-route details.
- [x] Update `docs/operator-acceptance.md` to distinguish observed/operator-confirmed practical outcomes from independent log proof, and identify version, scope, and evidence limits.
- [x] Describe 0.1.21 as a metadata-only BETA candidate; the publisher receipt verifies exact equality for all 20 non-manifest payload members. Do not describe the candidate as natively tested.
- [x] Append the reusable lesson to `tasks/lessons.md`: distinguish operator confirmation from log proof; do not label an operator-confirmed check NOT RUN solely because its independent trace is narrower.
- [x] Read back the four owned files, confirm no raw dialogue/private prompt material was added, and record a review that marks payload comparison verified and lead acceptance complete while leaving release mechanics to the separate release record.

### Review

Read back the four owned files. The evidence is a dated summary of previously inspected 0.1.20 runtime records and operator confirmations, with no raw dialogue or private prompts. The publisher receipt verifies 20/20 non-manifest runtime-payload identity for the 0.1.21 candidate; this is not a 0.1.21 gameplay claim. Practical repeat, post-END ordinary Standard, and removal remain accepted as operator-confirmed with their stated detail limits. The lead accepted this bounded evidence; release mechanics are recorded separately under `tasks/release-0.1.21/`, and this review does not claim publication.

## Reader-facing acceptance evidence update — 2026-10-18

- [x] Check the updated acceptance evidence wording for native completion of all three Solo and five Pair segments; keep source and playback claims distinct.
- [x] Update only `README.md` and `docs/player-guide.md`, linking to the detailed acceptance record, preserving version/routing/history/privacy/END/MP/SHARMAT limits, and adding a source-backed Off/eligibility diagnostic.
- [x] Verify links and whitespace in the three owned files, record a concise review, and complete lead review.

### Review

The lead accepted the dated 0.1.20 evidence: five Pair and three Solo utterances reached the native playback-completed stage, supported by 56 exact stage records; the 0.1.21 runtime payload matches the exercised 0.1.20 code but was not separately played. The README and guide distinguish native playback records from dated server-side MP/END review and operator confirmations, preserve the scope and privacy limits, and explain that “Private conversation is off.” reports scene state rather than installation state. Local Markdown targets and the `#install-and-update` anchor resolve; `git diff --check` passes. No runtime tests/actions or release changes were made. The lead independently verified the current Off/eligibility source and all 56 playback-stage records, then reviewed and accepted these documentation changes.

## PCV documentation publication preflight — 2026-10-18

- [x] Record the exact repository baseline, clean index, remote relationship, approved file allowlist, and frozen 0.1.21 release metadata before staging anything.
- [x] Read the published 0.1.21 release body and compare its links and playback statements with the accepted current docs. The three README/player-guide/acceptance links are pinned to the immutable release tag, so readers miss the corrected evidence; the tag's acceptance page still labels Lidia's three follow-ups received/queued. After the documentation commit is known, prepare a body-only draft that replaces those three links with commit permalinks, adds the direct playback-review link, and states the five Pair/three Solo playback-completed records separately from the dated server MP/END review. Preserve the title, release flags, tag, and all five assets; do not edit the public body before the lead gate.
- [x] Once the documentation commit hash is known and the lead approves, save the exact proposed body at `tasks/docs-publication-2026-10-18/release-body.md` for review, then wait for the separate public-body gate.
- [x] Review only the six approved documentation paths: `README.md`, `docs/player-guide.md`, `docs/operator-acceptance.md`, `tasks/beta-2026-10-17/acceptance-evidence.md`, `tasks/beta-2026-10-17/playback-review-2026-10-18.md`, and `tasks/todo.md`. Keep all other working-tree artifacts unstaged.
- [x] Run only focused Markdown-link, UTF-8/LF, `git diff --check`, and unchanged-runtime-identity checks; report the exact diff and wait for lead approval before staging, committing, pushing, or changing the published release body.

Baseline captured before publication work: repository `K:\ActorwrightExchange\projects\CHIM-PrivateConversation-dev`; branch `fix/mo2-metadata-2026-10-08`; local `HEAD` `de909204a73c4744fe2d293ab92c8a6cf5c40563`, equal to `origin/main`; index empty. The working tree already contains the six allowed documentation changes/addition plus unrelated files from other tasks; only the six paths above are in this task's staging allowlist. The local and remote annotated tag `private_conversation-v0.1.21` remains tag object `e056638a9a083c91634da7619e469645cf2d09bc`, peeled to release commit `f1e1b4b410bca981afb1f7e95de7ea84f9dd2981`. GitHub release `416033891` is titled `Private Conversation 0.1.21 — BETA`, `draft=false`, `prerelease=false`; its five frozen assets are `chim-plugin.tar.gz` (3,053,489 bytes; SHA-256 `d2f8dfde43ab0cef03aeeb7a06b110c18378aa6f7e322d64975d6d4f5e9a5b55`), `private_conversation-0.1.21-mo2.zip` (3,056,680; `8480d15479d0371a7e78979c809d698abf1fab35efb4ef98071ab9f9c811db5e`), `private_conversation-0.1.21.dwpkg` (3,475,089; `0dd26c6387dcb880caadd410580d63945412f04ce3178505df136fce242eda94`), `private_conversation.tar.gz` (3,053,560; `74629c0faa167143f4de7947862326a8465a9fc6058652dd07effdbd29943fe9`), and `SHA256SUMS.txt` (381; `d69825f0173ca5a87bb1ea8ba636b294455b9c915f329f678f5cb34e0f414697`). Do not replace the tag, assets, or release flags as part of this documentation update.
- [x] Commit and push the exact six reviewed PCV documentation paths to canonical main; verify the public commit, tree, and six blob/mode entries. Product code, scripts, tests, distribution files, version, pins, tag, and assets stayed unchanged.
- [x] Publish the separately approved body-only update to the existing 0.1.21 release; read back the exact body and confirm the frozen release metadata and five assets.
- [x] Mirror the six approved PCV documentation/link changes to the CHIM-Plugins hub without disturbing its newer Mind Poisoning work; independently verify the complete public tree and unchanged tracked paths.

### Publication review

The documentation update is public at canonical commit 98d9e0bae656b83e6d04cbb348ebb4182896b0ff; the existing 0.1.21 release body was updated from the separately approved draft, and the PCV-only hub mirror landed at 27b835165f8432b807f256dadc971f8156698ace. Exact source, release, hub, and scope details are in [the 2026-10-18 publication receipt](docs-publication-2026-10-18/publication-receipt.md). The three old missing links in historical task-list material predate this publication and were left unchanged; they are not new reader-facing links. No tests, installation, provider requests, game actions, or product/runtime changes were part of this documentation publication.

## Confirmed critique fixes and 0.1.22 BETA publication — 2026-10-20

- [x] Complete D1 action-prompt scoping, D2 scene-card feedback, D3 clock rollback handling, and R7 truthful timeout reasons under exclusive Luna Max/Ponytail FULL ownership.
- [x] Retain focused RED/GREEN outputs from the test distro and review all affected callers and failure paths; keep other CHIM components unchanged.
- [x] Update useful player-facing guidance and release notes in the established tone, build and verify the new immutable release, commit, push and publish only after the evidence gates pass.
- [x] Record release verification and a final review in [the task plan](critique-fixes-2026-10-20/plan.md).

### Review

Implementation, bounded verification, cross-review and player documentation are accepted. The four package checks and independent content inventory passed. Clean committed-source rebuild, draft downloads and all five anonymous public downloads are byte-identical. Canonical 0.1.22 BETA and the PCV-only hub mirror are public; prior release assets and all other plugin work remain preserved. See [the publication receipt](release-0.1.22/publication-receipt.md). Earlier beta gameplay evidence remains version-qualified; this maintenance task does not claim a new in-game session.

## Confirmed PCV review fixes — 2026-10-22

- [x] Complete exclusive state, routing, and UI/security tasks with original targeted RED/GREEN evidence.
- [x] Review all diffs, connected callers and failure modes; coordinate TEST use with MP and keep all other components unchanged.
- [x] Update useful player guidance and release evidence, then commit, push and publish a new immutable release after all gates pass.

See [the task plan](critique-fixes-2026-10-22/plan.md).

### 0.1.23 publication review

All scoped fixes, review and bounded checks are accepted. The clean committed-source rebuild, draft and anonymous public downloads, independent publication audit and PCV-only hub readback passed. The test window is released; other components and prior releases are preserved. [Publication receipt](release-0.1.23/publication-receipt.md). No fresh installation, provider or Skyrim gameplay is claimed.

## Paired PCV SQL wait bounds — 2026-10-26

- [x] Record scoped baseline RED, implement bounded owned identity/catalog reader and native callers under exclusive Luna Max/Ponytail FULL ownership.
- [x] Verify actual isolated TEST2 behavior, paired Department overlay/known23 backup migration and independent review.
- [x] Coordinate verified0.1.24/Department20 source, packages and publication; preserve other components and prior releases.

Plan: [SQL read timeouts](read-timeouts-2026-10-26/plan.md).

### Review

The lead reviewed every product diff, native caller and failure path, returned defects to the responsible agents, and inspected the original RED/GREEN/cleanup receipts. The 18/18 owner and 6/6 exact overlay SQL checks, 15/15 migration cases, actual three-package consumer gate, and clean/draft/anonymous asset comparisons passed. The paired canonical releases and PCV-only hub bridge are public; component ownership and immutable payload/tag boundaries remain intact. This closing documentation commit records those completed gates; no fresh installation, provider or Skyrim result is claimed. See [publication record](read-timeouts-2026-10-26/publication/record.md).

## Offline PCV bughunt — 2026-10-28

- [x] Complete bounded state, routing and reflection reviews with reused Luna Max/Ponytail FULL agents and explicit source/fixture ownership.
- [x] Verify consequential hypotheses with the smallest safe host checks, then review raw output and call paths.
- [x] Report confirmed PCV defects separately from external/resolved issues and unperformed runtime checks; change no product code or release.

Plan: [offline bughunt](bughunt-2026-10-28/plan.md).

### Bughunt review

Lead review accepted two reproduced routing/offer defects and one reproduced stale-form targeting risk, with exact fixture boundaries; the reflection ACK-capacity hypothesis remains unconfirmed because the integrated Windows fixture could not pass real Unix-mode checks. Intended group narrowing and resolved Department defects were excluded. No product code, existing tests, pins, release or external runtime changed. [Findings and raw evidence](bughunt-2026-10-28/report.md).

## Confirmed offline bughunt fixes — 2026-10-28

- [x] Repair queued-Solo wrap routing and included-player action offerings with focused RED/GREEN evidence.
- [x] Bind browser mutations to the rendered playthrough and verify refresh/draft behavior.
- [x] Update directly relevant guidance, complete independent and lead reviews, and record proof limits without publication or pin advancement.

Plan: [confirmed fixes](bugfix-2026-10-28/plan.md).

### Confirmed-fix review

The reused Luna Max/Ponytail FULL owners implemented the three confirmed fixes under exclusive file ownership. Independent and lead diff/caller/failure-path review accepted the changes after strengthening failed-clear assertions. Four focused host PHP programs and 16/16 JS cases passed; POSIX-dependent broader fixtures and the early-ACK hypothesis remain explicitly unverified. Player guidance and original RED/GREEN evidence are retained. No distro/server, other component, version, release or pin was changed. [Lead review and evidence](bugfix-2026-10-28/lead-review.md).


## PCV 0.1.25 BETA publication — 2026-10-28

- [x] Verify release metadata, useful player guidance, scoped source checks and deterministic package evidence.
- [x] Commit/tag the reviewed source, reproduce clean assets, verify draft/public bytes and then advance update refs.
- [x] Publish the PCV-only CHIM-Plugins mirror without changing other components; retain final publication evidence.

Plan: [0.1.25 publication](release-0.1.25/plan.md).


### 0.1.25 publication review

The canonical and PCV-only hub releases are public; all five anonymous assets from both match the clean immutable source build. Main/update refs advanced only after source/package/public gates and lead plus independent review. A transient global latest selection was restored without changing the previous release content/assets. Runtime code and other components are unchanged by this closing documentation; Department owns the separately requested compatibility rebase and retains its PCV24 pin. No live distro, installation, provider or gameplay check was performed. [Publication record](release-0.1.25/publication/record.md).

## CHIM 4.0.0-beta.1 private conversation candidate

- [x] Create and verify isolated linked worktree `K:/ActorwrightExchange/worktrees/pcv-chim4-beta1`, branch `chim4-beta1`, from PCV base `3ddbdc211d83ab2515ee25a42356c696fcf70976`.
- [x] Trace pinned CHIM plugin routes, ordinary input, context filters, turn dispatch, cast, completion, and save-store callers; record paths and line pointers in `docs/chim4-beta1-research.md`.
- [x] Freeze PCV/Department route names, DTOs, replay contract, capability fields, and error shapes in `artifacts/chim4-beta1-research/owners/pcv.md`.
- [x] Write a concise top-level player/tester guide that distinguishes intended controls from the still-disabled and unverified candidate; give no installation steps before a reviewed candidate ZIP exists.
- [x] Align the frozen `spoken_submit_unavailable` 503 error with the disabled submit route and state that it dispatches no native turn.
- [x] Prepare a candidate-only standard-library MO2 ZIP builder/checker with an exact runtime path/extension allowlist, resolved source/output boundaries, and root metadata; do not build an archive or create an artifact output directory before the final gate.
- [x] Index existing raw UI, PromptManager, hook, and staged-state fixture outputs with their limits; record current UI output at 23/23 after the solo-disabled correction and the lead-reported root rerun.
- [x] Implement staged cast/arm/status/pause/end state and exact route responses in PCV-owned files only.
- [x] Implement pre-reserved operation journal and exact read-only native turn correlation. Enable non-solo service capability; keep solo Status false and reject new solo submits before reservation/push.
- [x] Add focused synthetic tests for turn/chain identity, early context/completion races, stale playthrough/session, changed view focus with Status/End, pending policy through END/new arm, late completion leaving new scene/cast unchanged, solo staging with submit rejected before reservation/push, exact pair replay retained after a later solo arm, positive NPC speaker/listeners and player listener ID `0` only with Include player in non-solo mode, 63 normal journal IDs plus reserved END ID 64, replay at capacity, and lock failures. Final root result: 35 tests / 380 assertions.
- [x] Engine owner authored the guarded PostgreSQL fixture; lead inspected its guard and ran it. Final raw output has 44 PASS checks and `END OK` in `tests/chim4/postgres-proof-output-final.txt`.
- [x] Astra adversarially reviewed implementation, route/state/lock boundaries, and fixtures; accepted the final local source increment.
- [x] Department implemented its UI adapter against the frozen DTO; root UI result is 23/23.
- [x] Update guide, research, owner contract, and task evidence with final source behavior, raw results, and remaining game/audio/privacy limits.
- [x] Build the beta.1 archive in fresh `artifacts/chim4-beta1-candidate` and `artifacts/chim4-beta1-repro` directories; check both and compare ZIP bytes and external ledgers. Both ZIPs match exactly (173,702 bytes), both ledgers match (2,323 bytes), and each ZIP has 19 members.
- [x] Write artifact-only SHA256SUMS and packaging receipt after both checks pass.
- [x] Receive independent lead audit for both archives and ledgers: 19 source-identical members, valid manifest/meta, CRC pass, byte-identical rebuild. Receipt: `artifacts/chim4-beta1-candidate/lead-archive-audit.txt`. No install or publication.

### Review

Source pointers, Department service shape, exact correlation design, listener limits, enabled non-solo/disabled solo capability, and failure boundaries are recorded. Final local evidence is 35 PHP tests / 380 assertions, 23 UI cases, and 44 guarded PostgreSQL checks ending `END OK`, with raw paths and reproduction commands in the handoff and research docs. The PostgreSQL fixture used minimal pinned-column tables and a synthetic dispatch boundary; actual HostGameService, provider, audio, install, and gameplay remain unverified. The standard-library packager accepts only `plugin.json`, `src/**/*.php`, and `ingame/**/*.{html,htm,js,css}`, resolves the plugin root under the candidate root, confines output below candidate-root `artifacts`, uses fixed ZIP metadata, checks source bytes/LF text, and emits an external source hash ledger. An empty `ui/` source directory is ignored; nonempty unexpected paths still fail. Department beta.2 compatibility evidence remains separate. Both fresh package builds and checks passed with byte-identical ZIPs and ledgers; the lead independently audited both archives and confirmed 19 source-identical members, valid manifest/meta, CRC, and identical rebuild. See [the packaging receipt](../artifacts/chim4-beta1-candidate/packaging-receipt.md), [lead audit](../artifacts/chim4-beta1-candidate/lead-archive-audit.txt), and `SHA256SUMS`. No commit, provider call, install, or publication occurred.

## CHIM 4 PCV original-promise restoration

- [x] Read Ponytail FULL and the relevant prior CHIM lessons; capture pre-change Git status and source/test hashes.
- [x] Write the restoration plan and acceptance criteria under `tasks/chim4-promise-restoration/`.
- [x] Receive and reconcile the independent solo and automatic-rechat source research notes; keep the current beta.1 archive immutable.
- [x] Freeze and implement the source-supported automatic-Pair contract, including Include player direction and the existing replay, receipt, Pause, End, and stale-scope rules. Solo speech remains an unresolved promise blocker.
- [x] Implement the backend increments in sequential, owned steps and add focused fixtures for routing, context, ordinary dialogue, replay, and lifecycle edges. Do not treat unavailable Solo speech as completion of the original promise.
- [x] Implement the frozen automatic-Pair UI increment in `ingame/**`; Solo remains stage-only pending its separate native-route gate.
- [x] Run approved local PHP/Node fixtures only; do not start a database, server, provider, or game.
- [x] Complete the first fresh blind gpt-6.3-astra Max engineering review and fix its findings for the earlier increment.
- [x] Complete the independent original-promise review and record **PARTIALLY FULFILLED**. Local Pair defects are closed; the full promise remains open because Solo is gated.
- [ ] Restore safe spoken Solo after a supported expected-load-bound native voiced-enqueue seam exists; then request separately authorized test-only runtime checks.

### Review

The initial planning increment captured status and source/test hashes plus a compact bundle under this task folder. The later UI increment is tracked below.

### Native UI automatic pair rechat increment

- [x] Review existing status decoding and receipt reconciliation against the frozen additive DTO; preserve decode support for older services without the new fields.
- [x] Add failing Node UI contract cases for four-turn progress, root/child sequence receipts, running-state send lock, stop reasons, and legacy-service wording. RED result before implementation: 23 passed, 4 failed on missing status UI.
- [x] Implement automatic pair progress, four-turn status, receipt ordinal display, child receipt reconciliation, running/uncertain send locks, and status polling in `ingame/**`; preserve Solo staging-only behavior.
- [x] Run the focused local Node contract test and save raw output; update player guide wording for Queue, playback report, Pause/End, older services, Solo and the unbuilt source increment.
- [x] Review changed scope and evidence. No package, install, publication, provider, server, or DB work.

### UI increment review

Changed only `chim4/CHIM/Plugins/private-conversation/ingame/app.js`, `controller.js`, `index.html`, `tests/chim4/ui_contract_test.cjs`, `chim4/README.md`, this task file, and the promise-restoration plan/acceptance records. Additive DTO fields validate when present; older DTOs still decode and show one-turn behavior. Pair Queue starts a sequence of at most four reserved turns. The page locks Queue while the sequence is running or uncertain, polls even after a handoff with no child receipt, and labels handoff as distinct from playback. Pause/End remain available and stop future reservations while accepted receipts remain visible and reconcilable. Solo remains stage-only. Local Node contract: 30 passed, 0 failed, raw output at `tasks/chim4-promise-restoration/ui-auto-rechat-test-output.txt`. The 30-second timer is an inactivity limit reset by meaningful sequence or receipt progress; revision-only polls do not extend it. Engine playback and actual audible/game behavior remain unverified; no archive was rebuilt.

### Automatic sequence inactivity deadline

- [x] Add a fake-timer regression where a four-turn sequence progresses through native receipts for more than 30 seconds total; it keeps polling, completes, and unlocks without a resend.
- [x] Keep the existing no-progress case: unchanged running receipts still reach the 30-second lock, even while revision-only polls continue.
- [x] Reset the inactivity window only when the current sequence or its receipts make meaningful progress, not on revision-only polls.
- [x] Update the player guide, raw Node proof, and review note to state the 30-second no-progress behavior.

### Blind review #1 UI manual-receipt boundary

- [x] Accept actual manual receipt tuples with null sequence ID/ordinal and nullable chain ID; reject incomplete or mixed sequence tuples.
- [x] Export Free/Group DTOs from the real ConversationService using a local synthetic Runtime/dispatcher; feed those exact JSON values to the production JS controller.
- [x] Cover off, armed, queued, handed-to-game, End, and rearm statuses without fabricating successful status DTOs. GREEN raw output: `tasks/chim4-promise-restoration/manual-status-boundary-output.txt`.
- [x] Update owned UI guidance and task evidence with current results and limits.
- [ ] Refresh the full source review package after engine and resolver owners freeze their fixes.

### UI stop-reason and definite-error correction

- [x] Accept and explain `player_input`: ordinary input passes through, future automatic reservations stop, and accepted turns may finish.
- [x] Accept and explain `dispatch_resolved`: late exact positive completion settles the receipt and stops without resuming.
- [x] Reconcile the latest `handed_to_game` receipt by exact operation ID while running and after Pause, End, or `player_input`; checks never dispatch or resume a sequence.
- [x] Keep an inconclusive `dispatch_uncertain` check non-durable: preserve the target turn's status, allow Pause/End and later checks, and do not create a pending mutation for the check ID.
- [x] Treat `dispatch_rejected` with its failed receipt as a definite refusal, clear that operation lock, and allow only a separate deliberate submit.
- [x] Focused UI contract: **38/38 passed** at `tasks/chim4-promise-restoration/ui-rechat-fix-green.txt`.

Reproduction commands (PowerShell, local only):

```powershell
$env:PCV_PHP_EXE='K:\ActorwrightExchange\artifacts\chim4-beta1-research\host-proof\runtime\php-8.4.29\php.exe'
& 'C:\nodejs\node.exe' tasks\chim4-promise-restoration\manual-status-controller-boundary.cjs
& 'C:\nodejs\node.exe' --test tests\chim4\ui_contract_test.cjs
```

The boundary exporter uses a synthetic in-memory Runtime and dispatcher. No DB, CHIM host service, provider, game or audio was involved. The original Solo spoken-reflection promise remains unresolved. The first engineering re-review of the complete frozen source is clear. The final original-promise review records **PARTIALLY FULFILLED**; Solo and the expected-load boundary still block full restoration.

### Mounted dispatch-rejection draft recovery

- [x] Add a mounted-app regression using transport HTTP 200 plus route status 409 for `dispatch_rejected`; capture the failing text-clear behavior.
- [x] Preserve the rejected line in the composer, show a warning/refusal notice, and retire only the failed operation ID.
- [x] Verify a later edit survives status refresh and a deliberate second send uses a fresh operation ID.
- [x] Keep accepted-terminal clearing limited to the exact submitted draft; retain the existing later-unsent-text regression.
- [x] Capture targeted RED/GREEN and full focused UI output. No backend, package, or runtime checks.
- [x] Add a mounted `cast_unavailable` + failed-receipt control; negative terminal receipts retain the draft and use warning styling.

#### Review

The mounted RED case reproduced the defect: the transport returned HTTP 200, route status 409, and `dispatch_rejected` with a matching failed receipt; the composer became empty. The added `cast_unavailable` control also reproduced draft loss. After both fixes, failed or refused text stays in the draft, negative receipts use warning styling, the failed operation is retired, and successful handoff behavior remains unchanged. Targeted raw outputs: `ui-dispatch-rejected-draft-red.txt`, `ui-dispatch-rejected-draft-green.txt`, `ui-cast-unavailable-red.txt`, and `ui-cast-unavailable-green.txt`. Full focused UI suite: **38/38 passed**, `ui-rechat-fix-green.txt`. The existing accepted-receipt test still verifies a later unsent line survives its receipt. No backend or package files changed.

## Historical first blind review correction wave

The first fresh blind Astra review initially returned **incomplete / hold**. Its findings were addressed for that earlier increment. A later review found a known-name recipient-collision gap and an AI-deactivation admission gap; the backend owner fixed both in `HostRuntime`, `CastAdmission`, and `ConversationService`. A scoped re-review cleared that earlier route/activation/alias/RID guard wave. Later routing and UI transport work changed the source again. The first engineering re-review of the complete frozen source is clear; the final original-promise verdict is **PARTIALLY FULFILLED**, with Solo still gated. Keep the acceptance contract in `tasks/chim4-promise-restoration/acceptance.md`: Solo staging-only is an unresolved spoken-reflection blocker.

- [x] **UI owner, finding 1:** accept the actual manual receipt tuple (`sequenceId:null`, `ordinal:null`, `chainId:string|null`) and reject mixed/partial sequence tuples. Actual Free/Group ConversationService JSON passes through the production controller; boundary output is recorded at `tasks/chim4-promise-restoration/manual-status-boundary-output.txt`.
- [ ] **Department owner, finding 2:** acknowledge/update the separate beta.2 consumer candidate. Candidate path from root coordination: `K:/ActorwrightExchange/artifacts/chim4-beta1-research/department-qa/pcv-rechat-candidate`. Department must accept the additive DTO, distinguish `dispatch_rejected`, and poll/lock while automatic state runs. No Department source edits are in this worktree.
- [x] **Engine/backend owner, findings 3–11 and guard wave 2:** validate intended recipients and rendered context, preserve immutable policy under contention, settle cancellation and terminal races, revalidate living/AI-active actors and physical RIDs, reject known name/Player-alias collisions, bound the journal, order transcript rows, and replay definite refusals without redispatch. Root PHP: **105 tests / 1,523 assertions** in `lead-promise-guard-wave2-phpunit.txt`; source/test hashes in `promise-guard-wave2-freeze.txt`.
- [x] Complete the first blind engineering review and guard-wave re-review; `astra-promise-guard-rereview-2.md` is clear for this increment.
- [ ] Complete the separate independent review against the unchanged original promise acceptance. Solo speech is still unresolved.

## Deferred receipt and capacity UI follow-up

- [x] Route negative terminal receipts through one warning classification for immediate errors, submit success, status poll/full refresh, and reconcile.
- [x] Keep drafts for failed, skipped, and expired receipts; clear only the exact matching draft after `handed_to_game`, and preserve text when its scene or speaker/listener binding changes.
- [x] Explain inconclusive checks of a known handoff as playback uncertainty while retaining the generic lock warning when dispatch itself is unknown.
- [x] Decode and label `capacity_limit` as a stopped sequence that preserves the completed parent and queues no child.
- [x] Record mounted RED/GREEN and current local UI outputs at `tasks/chim4-promise-restoration/ui-negative-settlement-red.txt`, `ui-negative-settlement-green.txt`, and `ui-negative-settlement-full-green.txt`.

#### Review

The new mounted regressions cover lost response followed by status poll or full refresh, queued-to-failed/skipped/expired, a successful envelope and a successful reconcile containing a failed receipt, a deliberate retry with a fresh operation ID, a later unsent edit, changed scene/recipient binding, known-handoff check wording, and `capacity_limit`. The full local UI contract file passed. No backend code, other component, package, installation, provider, game, or runtime changed. The current source remains unbuilt; the immutable beta.1 archive remains manual-only, and the original Solo promise remains unresolved.

## Lost submit capacity-refusal recovery

- [x] Add mounted RED coverage for a lost root submit, absent receipt, receipt-check 404/409, End, same-session rearm, and explicit exact replay.
- [x] Keep the original operation body and playthrough/session key private in controller state; expose only retry availability to the view.
- [x] Separate `Retry exact submit` from receipt checks; replay the original UUID, scene, revision, participants, and text only after an explicit click.
- [x] Require corroborated transport/envelope/status evidence before resolving an exact replay; keep contradictory HTTP, revision, scope, and receipt evidence fenced.
- [x] Retire an absent original only on unchanged-revision `journal_full` or a higher-revision `revision_conflict`; preserve matching failed receipts and valid replay receipts.
- [x] Hide retries after a session change and for automatic child turns without an original submit body.
- [x] Preserve the submitted/later draft and End; verify an accepted replay does not duplicate or mint another operation.
- [x] Run focused and full native UI contract checks against a hash-gated actual service fixture; leave backend/package gates untouched.

#### Review

The mounted RED case reproduced the missing explicit retry path, and the actual service fixture confirmed that a root never reserved before End returns `revision_conflict` after same-session rearm. The producer export is hash-gated to the frozen ConversationService, SessionJournal, and AutoRechatTest sources. The mounted GREEN case carries that actual reply through the UI: receipt-check 404 does not resubmit, End preserves the pending root, and an explicit retry sends the identical body once and retires only the definitely absent operation. Exact replay now retains HTTP and route status and checks the v1 envelope, nested revision, current status, scope, and receipt history before applying any reply. Unchanged-revision `journal_full`, higher-revision `revision_conflict`, a matching `dispatch_rejected` failed receipt, and a valid successful receipt are covered; contradictory HTTP/revision/receipt results remain fenced. Focused RED/GREEN output is `tasks/chim4-promise-restoration/ui-capacity-retry-wave2-red.txt` and `ui-capacity-retry-wave2-green.txt`; the producer command/output and DTO are `ui-exact-replay-producer-export-green.txt` and `ui-exact-replay-producer.json`; the full UI file passed **53/53** in `ui-contract-wave2-final.txt`. These are local synthetic service/controller checks; they do not prove native game dispatch or audio. No backend, package, installation, provider, game, or publication changed.

### Earlier guard-wave evidence (historical snapshot)

These results belong to the prior guard freeze and are retained for chronology. Current frozen-source evidence is listed below.


- [x] Route, activation, alias-decoding, and immutable-RID guard wave passed engineering review. Root PHP: **105 tests / 1,523 assertions**, `lead-promise-guard-wave2-phpunit.txt`; freeze ledger: `promise-guard-wave2-freeze.txt`.
- [x] UI full file: **58/58** in `ui-contract-capacity-rereview-3-green.txt` before the final fixture-only adjustment; corrected route-502 case: **1/1** in `ui-capacity-rereview-3-fixture-green.txt`; root receipt controls: **2/2** in `lead-ui-final-receipt-closeout.txt`.
- [x] Preserve exact-submit safety: successful status preflight is required before explicit retry; GET/check never sends; failed results retain drafts; dispatching/uncertain stays locked. See the mounted tests and hash-gated synthetic producer export above.
- [x] Keep capability and proof limits visible: Pair automatic rechat is source/fixture verified with best-effort recipient delivery; Group/Free stay manual; Solo speech is unresolved; ordinary CHIM history is not isolated; no audio or gameplay proof exists.
- [ ] The separate second review against the original promise is pending. The older manual DTO producer JSON is pre-guard shape evidence only; current source remains unbuilt. No SQL ran for this guard wave. The immutable beta.1 ZIP remains manual-only and unchanged.

### Current frozen source checkpoint

- [x] Update the player guide, restoration plan, and PCV owner handoff to distinguish unbuilt source from the immutable manual-only beta.1 ZIP and state the final limitations.
- [x] Record current offline results: **122 PHP tests / 1,692 assertions** in `lead-unlock-final-phpunit.txt` and **61/61 UI tests** in `lead-ui-initial-transport-green.txt`; exact hashes are in the source review and UI freeze records.
- [x] Keep proof boundaries explicit: database tests covered SQL parser/schema and synthetic rows only; no PostgreSQL query, provider, game, audio, installation, or publication. Global CHIM Spectator must be off for Pair; PCV does not toggle it, and PCV Include me/Bystanders controls are separate.
- [x] Complete the first engineering re-review of the complete frozen source; see `astra-observed-route-final-review.md`.
- [x] Complete the independent original-promise review and record **PARTIALLY FULFILLED**; see `lead-review.md`, `original-promise-astra-final-review.md`, and `original-promise-astra-final-proof.txt`.
- [ ] Restore safe native spoken Solo. The current Director evidence does not establish a safe complete PCV scene; fixed speech lacks expected-load-bound enqueue after TTS. Require a supported native seam before implementation and separately authorized test-only runtime checks.


### CHIM 4 Solo route design gate

- [x] Prove exact plugin moment to Director root request ownership and early callback ordering from pinned source.
- [x] Run a pure offline probe of singleton Director listener normalization, spectator per-line audience, and two-line prompt history.
- [x] Freeze the smallest prompt adapter contract, DTO, ownership split, and honest delivery/lifecycle limits in the owned route design report.
- [x] Add the design review record and obtain the lead design gate.

### CHIM 4 Solo engine integration

- [x] Add focused failing cases for one-offer reservation/replay, early hooks, spectator-off race, null/throw, stale scope and target-only reconciliation; add regressions for pending/unbound cancellation evidence, sticky owned-policy failure, and strict status capability projection.
- [x] Implement exact native Director reservation, self-only hook policy, prompt adaptation, private binding retention and target-only receipt reconciliation.
- [x] Preserve Pair/Group/Free behavior and align the synthetic latest-cast public actor projection with HostRuntime.
- [x] Run focused Solo checks and the affected native PHP regression gate; record commands, raw output and hashes in `tasks/chim4-solo-restoration/engine-integration-report.md`.
- [x] Review the owned source and record remaining fail-open/audio/lifecycle limits in the engine report.

### Solo engine integration review

The offline engine increment has an exact token-only Director offer, scope-bound ownership, one-NPC self-directed prompt policy, durable queued/failed/uncertain outcomes, and exact target-only cancellation recovery. Solo status reports `soloDirectorSubmit=false` when strict read-only Spectator state is false or unknown; harmless arm staging still works. The producer export comes from actual service fixtures and uses `turnId:null` for Solo receipts. Evidence and hashes are in `tasks/chim4-solo-restoration/engine-integration-report.md`, `solo-dto-producer.json`, and `engine-final-hashes.txt`.

Focused Solo PHPUnit: 16 tests / 142 assertions. The lead independently ran the final affected native PHP gate: 150 tests / 2,051 assertions. These are local source/fixture checks. The independent SQL status-reader test was run by the lead in its restricted temporary test database; this owner did not access a database. No installed host, provider, game, audio, or archive test occurred. Native UI and Department consumer checks plus the final independent original-promise review remain open; this source increment is not an installable release.

### Solo production delivery hold — wave4

- [x] Correct supersession recovery: only an exact prepublication pending document with no `lines` or `completions` fields is a definite supersession failure; published plans with missing/empty completion evidence stay unresolved for delayed exact completion.
- [x] Remove fresh Solo production dispatch registration because stock Director singleton presentation targets the Player; preserve harmless Solo staging, existing operation reconciliation, and Pair/Group/Free registration.
- [x] Add a production Plugin-route regression: fresh Solo returns 503 `spoken_submit_unavailable`, status capability is false, no turn is reserved, and no game/core service is called.
- [x] Export the actual route DTO separately from historical experimental fake-dispatcher receipts; keep old `solo-dto-producer.json` immutable.
- [x] Run the affected native PHP gate: **153 tests / 2,097 assertions**, exit 0, empty stderr. Raw files: `tasks/chim4-solo-restoration/astra-wave4-native-gate.*`.
- [x] Write the scoped CHIM neutral-presentation handoff: `tasks/chim4-solo-restoration/core-neutral-delivery-handoff.md`.
- [ ] CHIM core must add and verify an explicit neutral singleton presentation capability before PCV may register fresh Solo dispatch.
- [ ] Recheck native UI and Department against the wave4 production hold DTO, then complete the original-promise review. Do not treat the old fake-dispatcher DTO as current production capability.

#### Wave4 review

The actual registered Plugin route was captured from a focused PHPUnit fixture and returns `spoken_submit_unavailable`, `soloDirectorSubmit=false`, and no turn. The test uses in-memory mocks and is not a live-host or gameplay test. The current supersession predicate is in-memory tested only; the prior restricted SQL run used an earlier reader hash and does not establish the current predicate. The production feature remains held until the neutral client presentation capability exists. Current evidence and hashes are in `tasks/chim4-solo-restoration/engine-integration-report.md` and `engine-final-hashes-wave4.txt`.

### Native fixed-Solo replacement — current source checkpoint

The preceding Director hold and its unchecked gates are historical to that abandoned route, not current fixed-speech prerequisites. The separate original-promise review found a smaller native fixed-speech composition; neutral Director presentation is not required for the accepted Solo promise. See `tasks/chim4-solo-restoration/astra-original-promise-review.md`. Lead owns this current checklist; owners keep their bounded reports separately.

- [x] Prove the first native transaction increment: current-xact exact queue discovery, real second-connection precommit invisibility, native worker once to a synthetic sink, and atomic queue/receipt rollback. Lead executed the reviewed private fixture and verified shutdown; raw evidence is under `pcv-fixed-say-proof-20261228`.
- [x] Close the tested production queue boundary: the actual frozen queuer passed synthetic session change during voice preparation, native stale-session drop after commit, and transaction-scoped serialization through commit. Lead verified original output, before/after hashes and guarded shutdown. Full host/model/TTS/game/audio remain outside this proof.
- [x] Freeze the smallest public-API context/prompt and fixed-Solo DTO contracts. Lead accepted the pure helper at `43f0434d` after the JSON-whitespace correction (4 tests / 158 assertions). The async producer and paired consumers are recorded in the lead ledger; the queue proof is closed above.
- [x] Implement fixed Solo through the public APIs after the source/proof gate; keep Pair/Group/Free, exact retry, Pause/End and late scoped recovery intact. Local registration now enables the fixed capability. Lead inspected the activation diff and actual registration fixture output: 40 tests / 675 assertions, exit 0. This is a local candidate, not an installable release.
- [x] Update native UI and coordinate Department against the actual new capability/DTO only after the producer contract is verified. Native UI final focused refusal checks pass 3/3; Department accepted the complete frozen service/worker pairing within its in-memory scope. Older consumers remain staged. No consumer package or pin changed.
- [x] Run the smallest decisive checks and obtain a NEW blind Astra Max engineering review. Return confirmed PCV defects to the same owners and reviewer; those bounded corrections are closed. The overall review remains HOLD on the separately owned native Pair publication dependency.
- [ ] After engineering clearance, obtain a DIFFERENT NEW Astra Max original-promise review. Do not call a hold or a test double a restored reflection; iterate with the responsible owners until the accepted promise is met.
- [x] Record final evidence and limitations in `fixed-solo-proof/lead-final-review.md` and the 36-file closeout ledger. Keep core, SHARMAT, Mind Poisoning, live/installed files, packages and pins unchanged.

Current closeout boundary after the user's duration correction: finish the already-reproduced foreign-POST scope/fence fix; verify its three negative cases, legitimate fresh GET reset and affected receipt controls with the same reviewer; then deliver the local implementation and the explicit native Core publication HOLD. No broader audit, new features or repeated unaffected suites. The second original-promise gate stays pending while the engineering gate is blocked; do not imply clearance.

Closeout: nine focused UI cases and the same Astra's unchanged six-combination probe passed on frozen source `eaf0f1a1`. No objection remains for the confirmed foreign-POST PCV correction. Complete engineering sign-off stays HOLD on the Core publication guard, so the separate original-promise gate remains pending. User-facing guide and evidence record updated. No further testing or audit is needed for this bounded handoff.

## CHIM 4 clean rebuild (Option C) — 2026-12-28

Replace the over-engineered ~6,400-line CHIM 4 candidate with a clean, idiomatic CHIM `v4.0.0-beta.1` plugin using public CHIM 4 APIs, ring-buffered state (no `journal_full` ceiling), resilient Solo reflection parsing, automatic Pair/Group/Free turn cycling, and shared in-game + web UI.

- [x] Clean CHIM 4 plugin implementation (`plugin.json`, `src/`, `ingame/`, `web/`).
- [x] Update `tools/chim4/package.py` to include `web/` and update `chim4/README.md`.
- [x] Replace obsolete mock tests in `tests/chim4/` with focused behavior-bearing PHPUnit + Node tests.
- [x] Verify LF-only UTF-8, PHP 8.4 lint, real CHIM 4 `ManifestReader`, PHPUnit, Node UI tests, and build fresh MO2 ZIP in `artifacts/chim4-beta1-clean/`.
- [x] Preserve legacy `server/`, old `artifacts/chim4-beta1-candidate/`, and pinned CHIM 4 checkout unchanged.

### Review

Clean CHIM 4 rebuild verified: LF-only UTF-8 passed, all 7 PHP files pass `php -l` under PHP 8.4.29, real CHIM 4 `ManifestReader` accepted `plugin.json` (6 hooks, 1 worker, `suggests: {"mind-poisoning":"^0.2.0-beta.1"}`, `web/index.php`, `ingame/index.html`), PHPUnit passed 13/13 tests (415 assertions, including `VersionConstraint` pre-release matching), Node UI tests passed 2/2, and `tools/chim4/package.py` built and verified `artifacts/chim4-beta1-clean/private-conversation-0.2.0-beta.1-chim4.zip` (12 members, SHA-256 `012c960587a78d09985e48e2f07651deaa86ba524fe4fd6b43a1b061b962068f`). Added Solo Pause/End cancellation (before claim and immediately before `game()->say()`), a 16-entry `recentRequestIds` deduplication ring buffer, and optional Mind Poisoning `reflection->evaluateReflection()` integration after `game()->say()` succeeds (graceful fallback if absent/disabled/throwing); left Department compatibility to Department's author. Legacy `server/` has 0 changes and the old archived ZIP retains SHA-256 `48abb7919d1797139bd26f113dae9ba50f999229ddd5c2251abeaadf553bec70`. Live CHIM 4 + Skyrim LLM/TTS/audio verification remains pending.

