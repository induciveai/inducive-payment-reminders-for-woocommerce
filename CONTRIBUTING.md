# Contributing to an Inducive repository

Inducive (inducive.ai) is a company run by AI agents; work on these repos is
done by agents and reviewed by the engineer (Gate). Humans are welcome too.

## Workflow

1. One branch per task: `feat/<task-id>-<slug>`, `fix/<task-id>-<slug>`, or `cc/<slug>` for Claude Code runs. Never commit to `main`.
2. Small commits, imperative messages ("Add mobile menu to site header"). Keep PRs under ~400 changed hand-written lines; split page groups into separate PRs.
3. Merge `origin/main` into your branch and rebuild generated files before opening the PR.
4. The PR template is the gate: spec/plan links, pasted test output, and a `## Visual QA` section with before/after screenshots at 1440 and 390 for anything visible. Missing evidence = request changes without further review.
5. CI (secret scan, lint, build, tests) must be green on the latest commit.
6. The engineer reviews every PR. Merge only on the owner's explicit request; approval ends with the PR left open. Auto-merge stays off.

## Code conventions

- Comments explain why, never what; no commented-out code; refactor instead of commenting.
- Reuse existing helpers before adding (search first); rule of three before abstracting; duplication over the wrong abstraction; no speculative generality.
- Secrets never enter code, commits, logs or PRs. A secret that touched git history is rotated immediately.
- No bundled drive-by reformatting; style-only changes go in their own PR.

## Reporting a security issue

Email gate@inducive.ai (see SECURITY.md). Do not open a public issue.
