# Releases: how a change becomes a version

For everyone who touches this repository: outside contributors, maintainers
and coding agents. End users get the plugin from
[wordpress.org/plugins/wpm-user-sync](https://wordpress.org/plugins/wpm-user-sync/)
and never need this page. The short, enforceable version of these rules is
in [`AGENTS.md`](../AGENTS.md).

## Where things stand

The plugin is published on wordpress.org as `wpm-user-sync`; `main`'s three
version markers say the last version released. The repository lives in the
DiluxOne organisation and is released by the organisation's pipeline, as
every DiluxOne plugin is ([The organisation's setup](#the-organisations-setup)
below): `release.yml` publishes (`dry-run: false`) once the maintainer
approves the deployment.

A change's changelog line is a file of its own, `changelog.d/<issue>.md`
(one bullet, `* …`), never an edit of `readme.txt`: two pull requests then
never touch the same lines. The release pull request writes the fragments
into the newest entry and removes them.

## Who does what

| | Outside contributor | Maintainer | The pipeline |
| --- | --- | --- | --- |
| Writes the change and its changelog bullet (`changelog.d/<issue>.md`) | yes, in the pull request | yes | never |
| Decides the type of the change (`type:*` label) | no | can override with a label | the Claude review, from the diff |
| Computes the next version | no | no | yes, from the labels |
| Decides that a version is ready | no | yes, by removing one line in `readme.txt` | never |
| Approves the publication | no | yes, in the `wordpress-org` environment | never |
| Sets the version markers | never | yes, in the release pull request | checks them on every pull request and before deploying |
| Deploys, tags, creates the release | never | never | yes, after the approval |

Nobody types a version into a file by hand, nobody touches SVN, and the tag
is created by the job.

## The flow

1. **A pull request merges into `main`**, squash-merged, green
   ([`CONTRIBUTING.md`](../CONTRIBUTING.md)). The Claude review labelled it
   `type:*` from the diff (a maintainer's label wins).
2. **The push to `main` runs [`Release`](../.github/workflows/release.yml).**
   It computes the next version from the `type:*` labels merged since the last
   `X.Y.Z` tag (`type:breaking` → major, `type:feat` → minor, `type:fix` or
   `type:perf` → patch; a maintainer's `version:*` label wins).
3. **A development build is published**, every time: the shipped tree stamped
   `<next>-dev.<N>`, as the one **Development build** pre-release (tag `dev`,
   asset `wpm-user-sync.zip`), replaced on every push. `make dist` builds the
   same tree locally.
4. **The readme says whether the version is ready.** The newest entry under
   `== Changelog ==` is headed `= X.Y.Z =` and, while the version is being
   built, its first line is exactly `Unreleased.`. With that line in place the
   run ends green as **Not ready** and nothing waits for anyone.
5. **The maintainer removes the `Unreleased.` line in a pull request** that
   also writes the changelog fragments into the entry and sets the three
   version markers to the version the labels give
   (`scripts/release-markers.sh prepare` in DiluxOne/.github does all three,
   opening a `= X.Y.Z =` entry when none is held). That is the release
   decision.
6. **The maintainer approves the deployment** in the `wordpress-org`
   environment.
7. **The job publishes** from the approved commit: checks the markers,
   validates the changelog, commits to the wordpress.org SVN (trunk, the tag
   and `.wordpress-org/` as the listing assets), creates the tag `X.Y.Z` and
   the GitHub release. wordpress.org holds an update for a few hours before
   networks receive it.

## Versions

Always three numbers, `X.Y.Z`:

| Part | When | Label |
| --- | --- | --- |
| **Major** | A big new capability, or anything that breaks something that worked | `version:major`, or `type:breaking` |
| **Minor** | Additions and improvements, compatible | `type:feat` |
| **Patch** | Bug fixes, security fixes, performance | `type:fix`, `type:perf` |

Breaking means a network or a developer has to change something: a new
minimum PHP or WordPress beyond what a minor announced, a removed setting, a
renamed hook, filter or stored key. `docs`, `test`, `ci`, `chore`, `build`,
`refactor`, `style` release nothing on their own.

The three version markers are the `Version:` header and the `WPMUS_VERSION`
constant in `wpm-user-sync.php`, and `Stable tag:` in `readme.txt`. They
always name a real version: the last one released, or, in the
release pull request and on `main` after it, the one being released.

**2.0.0.** The entry is headed `= 2.0.0 =`, a major version: besides the fixes and the new filters it raises Requires PHP from 7.4 to 8.0, so a site still on 7.4 stops receiving updates, and the automatic triggers behave differently (no sync on every sign-in, removals respected, roles never copied from the main site). The Upgrade Notice says so.

## The changelog is the release switch

```
= 2.0.0 =
Unreleased.

* The plugin is now called DiluxOne Multisite User Sync…
* Security: the new-site trigger gave each new site's members…
```

- **Write the notes as the changes merge**: a pull request that changes what a
  user sees adds `changelog.d/<issue>.md`, `<issue>` the number of the issue
  it closes, with its bullet (`* …`) written for users. It never edits
  `readme.txt`'s changelog: CI fails a pull request that does, except the
  release one (`scripts/changelog-fragments.sh` in DiluxOne/.github), and
  `make pre-pr` checks the same.
- **Never remove the `Unreleased.` line as part of another change.** The pull
  request that removes it is the release: it writes the fragments in and
  sets the version markers, nothing else.
- **After a release**, the fragments of the next changes wait in
  `changelog.d/`; the release pull request opens the next entry.

## The organisation's setup

What every DiluxOne repository shares is configured once, in
[DiluxOne/.github](https://github.com/DiluxOne/.github): the pull request
pipeline (`org-pull-request.yml`: conventions, the accepted-issue gate, the
Claude review, the auto-merge decision), the rulesets on `main` and on the
`X.Y.Z` tags, the issue forms, the pull request template, the community files,
the labels and the merge settings. What this repository keeps is its own:

- **The callers in `.github/workflows/`:** `plugin-checks.yml` (the fast
  checks, the wp-env suites and the daily run on `main`), `issues.yml` (the triage,
  the reproduction of a report the triage calls a bug or a maintainer labels
  `repro:run`, and the job that puts an accepted issue on the Multisite User
  Sync Project), `pull-request-comments.yml` (answers to
  `@dilux-bot`), `release.yml` and `svn-auth-check.yml`, with
  `slug: wpm-user-sync`, `main-file: wpm-user-sync.php` and
  `version-constant: WPMUS_VERSION`. The release and the SVN check call the
  shared workflows at `v5`, a protected ref of DiluxOne/.github that only an administrator moves (nothing is pinned to a commit, DiluxOne/.github#136).
- **`.github/review-policy.yml`** (the `wordpress-plugin` kind, the high-risk
  paths and, if the old display name should stop coming back,
  `retired-names`) and **`.github/review-suppressions.yml`**.
- **The environment `wordpress-org`:** deployment policy tag `*.*.*` plus
  branch `main`; required reviewers (the maintainers who may publish);
  environment secrets `SVN_USERNAME`, `SVN_PASSWORD` (the SVN password of the
  account that owns `wpm-user-sync`, not its login password) and
  `DILUX_RELEASE_PRIVATE_KEY`; environment variable `DILUX_RELEASE_CLIENT_ID`.
  After rotating the SVN password, run **SVN credentials check** from the
  Actions tab.

**Rehearsing.** With `dry-run: true` in `release.yml`, a run approved in the
environment does everything but the SVN commit, the tag and the release, and
its summary shows what would have gone out. 2.0.0 was rehearsed this way
before the first release from here; to rehearse again, a pull request of its
own sets it, and another sets it back.

## Release tags are permanent

Every `X.Y.Z` tag is the record of what went to every network: nobody deletes
or moves one. A deploy that failed before SVN is fixed and re-run; a wrong
release is fixed by the next patch. There is no undo on wordpress.org: to
roll back, ship `X.Y.Z+1` with the earlier code.
