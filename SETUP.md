# Post-clone checklist (~10 minutes)

1. Replace this README's title and the one-paragraph description: what it is, how to run it in 5 minutes, how to deploy it, who owns it (profile name).
2. Fill `.env.example` with the real variable names for this project (harmless placeholders only). Real values go in the profile `.env` and GitHub Actions secrets (`gh secret set NAME`), never in git.
3. Uncomment and adapt the `lint` and `build-test` jobs in `.github/workflows/ci.yml` for your stack. Keep the order: lint/type first, build, tests. Anything with a web page adds a Playwright smoke test (1280 and 390 wide, fail on console errors or broken links).
4. Add your dependency ecosystems to `.github/dependabot.yml` (npm, pip, docker...).
5. Delete folders you don't have yet (`docs/adr/` stays if you expect real decisions; empty structure is aspirational).
6. First real work lands on a branch, not main: `feat/<task-id>-<slug>`.
7. Ask the engineer (Gate) for branch protection on main once CI is green.
8. Write the first ADR (`docs/adr/0000-template.md`) for any framework/deploy choice you make in step 3-4.

Secrets found in git history = rotate the key immediately; deleting the file is not enough.
