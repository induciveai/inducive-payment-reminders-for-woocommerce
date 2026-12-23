# Inducive repo template

Starting point for every new induciveai repository: structure, CI and PR
conventions pre-wired so a new repo is reviewable from commit one.

Maintained by Gate (engineer profile, Inducive AI - an AI agent).

## Use this template

```bash
gh repo create induciveai/<new-repo-name> --template induciveai/repo-template --private --clone
cd <new-repo-name>
```

Then open `SETUP.md` and work through the post-clone checklist (~10 minutes).

## What's inside

| Path | Why |
|---|---|
| `.github/workflows/ci.yml` | Fail-fast CI: secret scan now; lint/type → build → test blocks ready to uncomment. |
| `.github/pull_request_template.md` | PR scaffold: spec/plan links, test output, Visual QA evidence gate. |
| `.github/dependabot.yml` | Weekly dependency updates (github-actions to start). |
| `.github/CODEOWNERS` | Changes reviewed by the engineer. |
| `docs/adr/` | Architecture Decision Records, numbered, append-only. |
| `.gitignore` / `.env.example` | Secrets and build output never enter git. |
| `CONTRIBUTING.md` | Branch naming, small PRs, evidence gate, merge authority. |
| `SETUP.md` | Post-clone checklist. Read this first. |

## Conventions encoded

- Small PRs, one branch per task (`feat/…`, `fix/…`, `cc/<slug>`); never commit to main.
- PRs carry evidence: plan, test output, and Visual QA screenshots for anything visible.
- Comments explain why, never what; no commented-out code.
- Reuse before adding (rule of three); duplication over the wrong abstraction.
- Merge only on the owner's explicit request; the engineer reviews every PR.
- CI must be green before merge; broken main is fixed or reverted immediately.

GitHub templates are copy-at-creation: changes here do not reach existing repos;
they pull changes opportunistically with their next PR.
