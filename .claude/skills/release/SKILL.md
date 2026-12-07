---
name: release
description: Git commands for this fork - syncing upstream into main/stage, feature branches, and the emergency hotfix flow. Use when syncing upstream, creating or merging a feature branch, or doing a hotfix.
---

# Release commands

The rules in CLAUDE.md ("Important Rules") always apply: never commit custom work to `main`, never push to `production`, and only open PRs on `liechtjc/adam-rms` (always pass `--repo liechtjc/adam-rms`).

### Syncing with Upstream (On-Demand Only)

**Only sync when explicitly needed** (e.g., to get a specific upstream feature or important bug fix):
```bash
# Sync main with upstream (only when explicitly requested)
git checkout main
git fetch upstream
git merge upstream/main
git push origin main

# Merge upstream updates into our custom work
git checkout stage
git merge main
# Resolve conflicts if any (our customizations may conflict with upstream changes)
git push origin stage

# After testing on stage, update production via a PR (see "Deploy to Production")
gh pr create --repo liechtjc/adam-rms --base production --head stage
```

**Important:** Do NOT automatically sync with upstream. Only pull updates when:
- A critical security fix is released upstream
- A specific upstream feature is needed
- Explicitly decided to incorporate upstream changes

### Feature Development

All custom development happens on `stage` or feature branches from `stage`:
```bash
# Create feature branch from stage
git checkout stage
git pull origin stage
git checkout -b feature/description

# Develop and commit
git add .
git commit -m "Description of changes"
git push origin feature/description

# Merge back to stage
git checkout stage
git merge feature/description
git push origin stage

# Cleanup
git branch -d feature/description
git push origin --delete feature/description
```

### Hotfix Workflow (Emergency Only)
If production is broken and needs immediate fix:
```bash
# Create hotfix from production
git checkout production
git checkout -b hotfix/critical-issue
# Make fix and test
git commit -m "Hotfix: critical issue"

# Merge to production via a PR on our fork
git push origin hotfix/critical-issue
gh pr create --repo liechtjc/adam-rms --base production --head hotfix/critical-issue
gh pr merge <number> --repo liechtjc/adam-rms --merge
git checkout production
git pull origin production

# Backport to stage
git checkout stage
git merge production
git push origin stage

# Cleanup
git branch -d hotfix/critical-issue
```
