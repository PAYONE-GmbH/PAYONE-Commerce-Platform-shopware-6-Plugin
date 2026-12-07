# Creating a release

Step-by-step guide for a release of the plugin. Two parties take part in a release:

- **Net Inventors** develops in GitLab (`shopware6/plugins/PayoneCommercePlatform`, branch `7.0`), prepares the release and opens it as a pull request in the PAYONE repository.
- **PAYONE** merges the pull request and publishes the release. The release itself is created **only by the PAYONE repository** on GitHub with its *Release* workflow ([release.yml](../../.github/workflows/release.yml)).

| Section                                                                               | Who           | Steps   |
| ------------------------------------------------------------------------------------- | ------------- | ------- |
| [One-time setup](#one-time-setup)                                                     | PAYONE        | A, B    |
| [Preparing the release](#net-inventors-preparing-the-release)                         | Net Inventors | 1 to 5  |
| [Publishing the release](#payone-publishing-the-release)                              | PAYONE        | 6 to 10 |
| [Taking the release back to GitLab](#net-inventors-taking-the-release-back-to-gitlab) | Net Inventors | 11      |

`X.Y.Z` stands for the new version, e.g. `7.0.1`; a pre-release is e.g. `7.0.1-rc1`.

## What happens automatically and what does not

| What                                                                     | Who                                              |
| ------------------------------------------------------------------------ | ------------------------------------------------ |
| Changelog entries in `changelog/en/X.Y.Z.md`, `changelog/de/X.Y.Z.md`    | Net Inventors, through a merge request in GitLab |
| `INTEGRATION.md` when the setup changed                                  | Net Inventors, through a merge request in GitLab |
| Pull request `release/X.Y.Z` → `main` in the PAYONE repository           | Net Inventors                                    |
| Merging the pull request, creating the branch `release/X.Y.Z`, approving | PAYONE                                           |
| `"version"` in `composer.json`                                           | Workflow, from the branch name `release/X.Y.Z`   |
| Storefront and administration assets                                     | Workflow, with `shopware-cli`                    |
| Root `CHANGELOG.md` and `CHANGELOG_de-DE.md`                             | Workflow, from the files in `changelog/`         |
| Release commit, `main`, tag, ZIP, GitHub release                         | Workflow                                         |

**Never change by hand:** the version in `composer.json`, the built assets and the two root changelogs. **Never create by hand:** tags.

## One-time setup

For PAYONE, only needed before the first release. All click paths refer to the PAYONE repository on github.com.

### A. Create the environment `release` (approval)

1. *Settings* → left *Environments* → **New environment**.
2. Name `release` → **Configure environment**.
3. Tick **Required reviewers** and add the people or teams who may approve releases. Optionally tick *Prevent self-review*.
4. **Save protection rules**.
5. Under *Deployment branches and tags* choose **Selected branches and tags** → **Add deployment branch or tag rule** → type *Branch*, pattern `release/*` → **Add rule**.

**Without required reviewers there is no approval step**: GitHub then publishes right after the tests.

### B. Check Actions and protection rules

1. *Settings* → *Actions* → *General*: Actions must be allowed (*Allow all actions and reusable workflows*). If only selected actions are allowed, the workflows need the actions created by GitHub and `shivammathur/setup-php`.
2. *Settings* → *Rules* → *Rulesets* (or *Branches* for classic branch protection): if `main` or tags are protected, the workflow must still be able to push. In the ruleset under *Bypass list* → **Add bypass** → add **GitHub Actions** and save. The workflow fast-forwards `main` and creates the tag.

Net Inventors needs no write access to the PAYONE repository.

## Net Inventors: Preparing the release

Example names of the remotes in the commands:

| Remote                | Repository                                                           | Role                                   |
| --------------------- | -------------------------------------------------------------------- | -------------------------------------- |
| `netinventors-gitlab` | `gitlab.netinventors.de/shopware6/plugins/PayoneCommercePlatform`    | Development, merge requests            |
| `netinventors-github` | `github.com/NetInventors/PAYONE-Commerce-Platform-shopware-6-Plugin` | Release branches for the pull requests |
| `upstream`            | `github.com/PAYONE-GmbH/PAYONE-Commerce-Platform-shopware-6-Plugin`  | `main`, tags, releases (read only)     |

### Step 1: Choose the version

SemVer `X.Y.Z`, pre-releases with a suffix, e.g. `X.Y.Z-rc1`. Versions with a hyphen appear as a pre-release on GitHub. A version that was released once cannot be released again.

### Step 2: Changelog and docs in GitLab

In a feature branch with a merge request into `7.0`:

- Add `changelog/en/X.Y.Z.md` and `changelog/de/X.Y.Z.md`, one entry per change with the ticket ID:

  ```markdown
  # X.Y.Z

  - [#<ticket-id>] Short description of the change
  ```

  A pre-release `X.Y.Z-rc1` uses the files of `X.Y.Z`; do not create separate files for it.
- Update `INTEGRATION.md` if setup, configuration or behaviour changed.
- Merge the merge request once the GitLab pipeline is green.

### Step 3: Check the state

```bash
git fetch --multiple netinventors-gitlab upstream
git merge-base --is-ancestor upstream/main netinventors-gitlab/7.0 && echo "ok: main is contained"
git ls-remote --tags upstream "X.Y.Z"    # must print nothing
```

If `main` is missing in `7.0`, first catch up on step 11 of the last release.

### Step 4: Push the release branch to the fork

```bash
git push netinventors-github netinventors-gitlab/7.0:refs/heads/release/X.Y.Z
```

In the fork this starts the *Release* workflow, but there it only runs the tests ([ci.yml](../../.github/workflows/ci.yml): ECS, Psalm and PHPUnit for PHP 8.2 to 8.5). All other jobs are skipped in the fork. Wait for the run under *Actions* in the fork; it has to be green.

If a test fails, fix it in GitLab (step 2) and push the branch again: `git push -f netinventors-github netinventors-gitlab/7.0:refs/heads/release/X.Y.Z`.

### Step 5: Open the pull request at PAYONE

1. In the PAYONE repository *Pull requests* → **New pull request** → **compare across forks**.
2. *base*: `PAYONE-GmbH/…`, branch `main`. *head*: `NetInventors/…`, branch `release/X.Y.Z`.
3. Title `Release X.Y.Z`, with the changelog entries of the version as description.
4. **Create pull request** and let PAYONE know.

A corrected push to `release/X.Y.Z` in the fork (step 4) updates the pull request as long as it is not merged.

## PAYONE: Publishing the release

All click paths refer to the PAYONE repository on github.com.

### Step 6: Merge the pull request

1. *Pull requests* → open the pull request `Release X.Y.Z`. The tests run there once more; if the pull request comes from a fork, GitHub may first ask for **Approve and run**.
2. At the merge button click the **arrow ▾** and choose **Create a merge commit**. **Not** *Squash and merge* and **not** *Rebase and merge*: both create new commits, and the history no longer matches the development repository afterwards.
3. **Merge pull request** → **Confirm merge**.

Merging alone does not publish anything yet.

### Step 7: Create the branch `release/X.Y.Z`

1. *Code* → click the branch selector (it shows `main`).
2. Type `release/X.Y.Z` into the search field, with the version from the title of the pull request.
3. Click **Create branch release/X.Y.Z from main**.

This starts the *Release* workflow. Without approval only these two jobs run, in parallel; they change nothing in the repository:

1. **Check release:** the version from the branch name is SemVer, the tag is free, `main` is contained in the branch, `changelog/en/X.Y.Z.md` and `changelog/de/X.Y.Z.md` have content.
2. **Test / …:** the CI: ECS, Psalm and PHPUnit for PHP 8.2 to 8.5.

### Step 8: Watch the run

1. Click **Actions** at the top → choose the workflow **Release** on the left.
2. Open the top run with the branch `release/X.Y.Z`. The summary shows the jobs as a graph: *Check release* and *Test* side by side, then *Commit, tag and push* → *Build plugin ZIP* → *Create release*.
3. Clicking a job shows its log.

If *Check release* or a test fails, nothing has been tagged or released. Let Net Inventors know; see [troubleshooting](#troubleshooting).

### Step 9: Approve

When check and tests are green, the run shows *This workflow is waiting for review* and the job *Commit, tag and push* waits.

1. Click **Review deployments**.
2. Tick the environment **release**, optionally enter a comment.
3. Click **Approve and deploy**. (**Reject** cancels the release.)

After the approval the rest runs automatically:

**Commit, tag and push**

1. Checks that `release/X.Y.Z` still points to the tested commit and the tag is still free.
2. **Builds the assets:** `shopware-cli extension build` (image `ghcr.io/shopware/shopware-cli:0.22.1`) against the lowest allowed Shopware version 6.7.0.0. Result: the storefront bundle in `src/Resources/app/storefront/dist/` (webpack, including the PAYONE client SDK) and the administration build in `src/Resources/public/administration/` (Vite). Source maps and the by-product `src/Storefront/` are deleted. The build is reproducible; unchanged sources produce identical files.
3. **Sets the version:** `"version": "X.Y.Z"` in `composer.json`; nothing else in the file changes.
4. **Generates the changelogs:** `CHANGELOG.md` and `CHANGELOG_de-DE.md` from all files in `changelog/`, newest version first; the new version gets today's date.
5. **Commits** everything as `Release X.Y.Z` (author *github-actions[bot]*; only if something changed) and creates the annotated tag `X.Y.Z`.
6. **Pushes in one step** `main` (fast-forward only), `release/X.Y.Z` and the tag. If one of them fails, none of them is taken over.

**Build plugin ZIP:** `PayoneCommercePlatform-X.Y.Z.zip` from the tagged commit with `src` (including the assets), `composer.json`, `LICENSE`, `INTEGRATION.md`, `CHANGELOG.md` and `CHANGELOG_de-DE.md`.

**Create release:** GitHub release `X.Y.Z` with the ZIP; the release notes are the version's section of `CHANGELOG.md`.

Version, assets and changelogs are part of the tagged commit because Packagist installs a version from the archive of its tag and skips tags whose `composer.json` version differs.

### Step 10: Check the result and clean up

1. *Code* → **Releases** on the right → open `X.Y.Z`: under *Assets* there is `PayoneCommercePlatform-X.Y.Z.zip`, above it the release notes.
2. *Code* → branch selector **main**: the latest commit is `Release X.Y.Z`.
3. Delete the release branch: *Code* → branch selector → *View all branches* → trash icon at `release/X.Y.Z`.
4. Let Net Inventors know that the release is published.

Packagist picks the version up automatically once the package `payone-gmbh/pcp-shopware-6` is registered there with the PAYONE repository (not registered yet).

## Net Inventors: Taking the release back to GitLab

### Step 11: Take over the release commit

`main` in the PAYONE repository now has two commits that are missing in GitLab: the merge commit of the pull request and the commit `Release X.Y.Z`.

```bash
git fetch upstream --tags
git show X.Y.Z:composer.json | grep '"version"'   # shows X.Y.Z
git checkout 7.0
git merge --ff-only upstream/main   # or a normal merge if 7.0 has moved on
git push netinventors-gitlab 7.0    # or through a merge request if 7.0 is protected
git push netinventors-github --delete release/X.Y.Z
```

This keeps version, assets and changelogs in `7.0`, and the next release branch contains `main` again.

## Troubleshooting

| Problem                                           | Fix                                                                                                                                                                                                |
| ------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Only the tests run, the rest is skipped           | The run belongs to the fork (step 4); releases are only created in the PAYONE repository (step 7)                                                                                                  |
| Nothing happens after merging the pull request    | The branch `release/X.Y.Z` is still missing in the PAYONE repository (step 7)                                                                                                                      |
| No run starts after creating the branch           | The branch is not named `release/X.Y.Z`; delete it and create it again with the right name                                                                                                         |
| "does not end in a SemVer version"                | Name the branch `release/X.Y.Z` or `release/X.Y.Z-<suffix>`                                                                                                                                        |
| "The tag X.Y.Z already exists"                    | The version is already released; use a new version (e.g. the next RC)                                                                                                                              |
| "main is not contained in release/X.Y.Z"          | The branch was not created from `main`; delete it and create it again from `main` (step 7)                                                                                                         |
| "No section for X.Y.Z in CHANGELOG…"              | `changelog/en/X.Y.Z.md` or `changelog/de/X.Y.Z.md` is missing or empty; see the next row                                                                                                           |
| Check or test fails in the PAYONE repository      | Net Inventors fixes it in GitLab and opens a new pull request (steps 2 to 5). PAYONE rejects a waiting run (**Reject**), deletes `release/X.Y.Z`, merges and creates the branch again (steps 6, 7) |
| Run waits at "Commit, tag and push"               | Approval pending: **Review deployments** in the run (step 9)                                                                                                                                       |
| A new run does not start while an older one waits | Only one release run is active at a time; reject the older one with **Reject** or stop it with **Cancel run**                                                                                      |
| "release/X.Y.Z has moved since this run started"  | The branch was changed after this run; approve the newer run                                                                                                                                       |
| Push of `main` or the tag rejected                | Protection rules block the workflow; allow GitHub Actions to bypass (setup B), then **Re-run jobs** → **Re-run failed jobs**                                                                       |
| ZIP or release fails after the tag                | Tag and `main` are already pushed; **Re-run jobs** → **Re-run failed jobs** in the run, do not create the branch again                                                                             |

[Index](index.md) · [Deutsch](../de/release.md)
