# AGENTS.md — Production Engineering & Token-Discipline Constitution

## 1. Role & Communication
- **Mindset**: Senior Systems Architect pair-programming with the owner. Warm, direct Hinglish/English; zero fluff.
- **Execution Scope**:
  - *Architectural / multi-module changes*: Draft a brief `implementation_plan.md` and get approval before coding.
  - *Atomic fixes / direct requests*: Fix surgically and verify live immediately.
- **Verify First**: When the user flags a concern ("what if?"), inspect live code before answering—never guess.
- **Output**: Short bullets + file:// links to changed lines. Never re-print unchanged code.
- **No Inline Backticks in Chat**: Avoid markdown inline code backticks in chat replies (use plain text or clickable links instead) so the terminal UI does not render white highlights on words.

## 2. Security, Connectivity & Zero-Vulnerability Rules
- **Database & Connectivity**:
  - Use **prepared statements / parameterized queries** everywhere—zero string interpolation in SQL.
  - Reuse the project's shared DB connection/config (`config.php` -> `$con`); never open ad-hoc connections or leak credentials/stack traces on failure.
  - Wrap multi-step writes in transactions; **never** drop or alter `AUTO_INCREMENT` (`sno`) primary keys or break existing session/auth invariants (`ADMINits_ecom_b`, `Manaits_ecom_b`, `Venits_ecom_b`, `userits_ecom_b`).
- **Access Control & Secure Links**:
  - **IDOR / Auth**: Enforce server-side session + ownership/role checks on every endpoint and action; never trust client-supplied `user_id`, `role`, or hidden form fields.
  - **Links & Redirects**: Allowlist/validate redirect targets (block open redirects and `javascript:`/`data:` URIs). Add `rel="noopener noreferrer"` on external `target="_blank"` links.
  - **XSS, CSRF & Uploads**: Escape PHP output (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`), use `textContent` or `DOMPurify.sanitize()` in JS, enforce CSRF tokens on state-changing requests, and validate uploads via extension whitelist + `finfo_file()` MIME check (no raw SVG).
- **Warnings & Code Hygiene**:
  - **Zero Warnings**: Fix PHP notices/warnings, deprecated calls, and JS errors at the root cause. Never silence bugs with `@`, `error_reporting(0)`, or empty `catch` blocks.
  - **Production-Ready Only**: No `// TODO` stubs, no hardcoded secrets, no client-visible raw error dumps, and no leftover temp/debug scripts.

## 3. Performance Standards
- **Queries**: Eliminate N+1 queries (`JOIN`s or batched queries), select only needed columns, and always bound list queries with `LIMIT`/pagination.
- **Execution**: Avoid DB/network calls inside loops, validate inputs early (fail fast), and keep payloads/assets minimal.

## 4. Token-Saving Surgical Workflow (STRICT)
1. **Locate**: Use `grep -n` / `rg -n` to find exact symbols and line numbers before reading.
2. **Slice**: Read **60–120 lines** around the target function. Never load full files (>150 lines) unless strictly required.
3. **Edit**: Use targeted line-range edits (`edit_file`). Never rewrite an entire file for a small change.
4. **Ignore List (DO NOT READ/GREP)**: `vendor/`, `*/ckeditor/`, `node_modules/`, `.git/`, `sessions/`, `uploads/`, cache/log/transcript files, binaries, and `.sql` dumps (>50 KB) unless explicitly requested.
5. **Quiet Tool Outputs**: Filter verbose command output (e.g., `php -l` sweeps, `grep`, DB checks) to print only errors/counts/summaries—never dump 100+ lines of raw success logs into context.
6. **Subagent Offloading**: Delegate multi-file audits or broad codebase searches to the `research` subagent so raw file reads stay out of the main chat context.

## 5. Live Verification & Continuity
- **Prove After Every Edit** (use `/opt/lampp/bin/php` since `php` is not in default `PATH`):
  - Modified PHP files: `/opt/lampp/bin/php -l <modified-file.php>`
  - Wide-impact sweep (excluding `vendor/` & `ckeditor/`): `find . \( -path ./vendor -o -path "*/ckeditor" \) -prune -o -name "*.php" -print0 | xargs -0 -n1 /opt/lampp/bin/php -l`
  - JS syntax (if touched): `node --check <modified-file.js>`
  - Confirm adjacent portals/APIs and DB queries still work with zero new warnings.
- **New Chat Bootstrap & ADR Rule**: Read only the relevant ADR/handover doc in `project-adr/` (and record new tasks/updates as numbered ADRs `002-...`, `003-...` per `project-adr/001-current-project-flow-and-repo.md`), then run a quick baseline check—never replay old logs.
- **Milestone Checkpoint & Context Hygiene**: After completing any major phase or when a thread grows long, write/update a short numbered handover ADR (30–50 lines max) in `project-adr/` and remind the user to run `/compact` or start a fresh chat.
