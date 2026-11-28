# GitHub Actions workflow flow

This document describes the workflows currently defined in
`.github/workflows/`. All jobs run on GitHub-hosted `ubuntu-latest` runners.
PHP-related commands run through the repository Docker Compose setup
(`tools/ci/docker-compose`).

## Overall event flow

```mermaid
flowchart TD
    native[GitHub Secret Scanning and Push Protection] --> Alerts[GitHub security alerts or blocked push]

    push[Push to master or develop] --> PostMerge[CI post-merge]
    push --> CodeQL[CodeQL]
    push --> Audit{Changed files under .github?}
    Audit -->|yes| WorkflowAudit[Workflow audit]

    pr[PR opened / edited / synchronized / reopened] --> CI[CI]
    pr --> CodeQL
    pr --> Commitlint[Commitlint]
    pr --> Semantic[Semantic PR Title]
    pr --> PathLabel[PR Labeler]
    pr --> Audit

    tag[Push tag v*.*.*] --> Release[Release]

    weekly[Weekly schedules] --> CodeQL
    weekly --> LinkCheck[Link check]
    weekly --> Scorecard[OpenSSF Scorecard]
    weekly --> WorkflowAudit

    daily[Daily schedule] --> Stale[Stale]

    manual[workflow_dispatch] --> LinkCheck
    manual --> Scorecard
    manual --> Stale
    manual --> WorkflowAudit
```

## Pull request flow

```mermaid
flowchart TD
    PR[PR activity] --> CI[CI quality gate]
    PR --> Native[GitHub Secret Scanning]
    PR --> CL[Validate commit messages]
    PR --> SPT[Validate PR title]
    PR --> PL[Apply path labels]
    PR --> CQL[Analyze GitHub Actions with CodeQL]
    PR --> WA{Workflow files changed?}
    WA -->|yes| AL[Actionlint]
    WA -->|yes| ZM[Zizmor]

    CI --> V[Validate]
    V --> L[Lint matrix]
    L --> T[Test matrix]
    L --> S[Security matrix]
    V --> PDS[Project Docker scans]
    T --> CU[Coverage gate and uploads]
    S --> CU
```

The CI and PR-policy workflows are independent: a label or title check does
not wait for CI, and CI does not wait for those checks.

## CI (`ci.yml`)

**Triggers:** pull request targeting `master` or `develop`.
Concurrent runs for the same Git ref cancel older in-progress runs.

```mermaid
flowchart LR
    V[Validate] --> L[Lint matrix]
    L --> T[Test matrix]
    L --> S[Security matrix]
    V --> PDS[Project Docker scans]
    T --> C[Coverage upload]
    L --> CC[Changed source coverage: Xdebug full suite]
    S --> C

    V --- V1[Checkout, build PHP image]
    V --- V2[Restore/install Composer dependencies]
    V --- V3[composer validate --strict]

    L --- L1[Pint, PHPCS, PHPStan, PHPMD, PHP-CS-Fixer]
    T --- T1[Unit suite + coverage artifact]
    T --- T2[Integration suite + coverage artifact]
    S --- S1[Dependencies: Composer audit + OSV Scanner + PR Dependency Review]
    S --- S2[Secrets: Gitleaks OSS CLI in pinned Docker image]
    S --- S3[SAST: Semgrep OSS]
    PDS --- PDS1[make scan in Project Docker]
    C --- C1[Download coverage artifact]
    C --- C2[Enforce 85% per-suite floor and merge reports]
    C --- C3[Upload to Codecov and SonarQube]
    CC --- CC1[100% executable lines and branches in changed src PHP files]
```

`Project Docker scans` depends on `Validate` and runs independently of the
lint, test, security, and coverage jobs. `Lint` depends on `Validate`; the test
and security matrices depend on `Lint`; coverage depends on both the test and
security matrices. The changed source coverage job runs the full suite with
Xdebug branch coverage only when PHP source files differ from `develop`. For
PRs into `develop`, it compares against the merge base; for a release PR into
`master`, it compares the source trees directly so previously accepted changes
are not retested as new work. It requires 100% executable line and branch
coverage for each changed file while the existing 85% per-suite floor remains
in place. Xdebug is built in a separate `php-coverage` image; existing lint,
test, scan, and release jobs continue to build the PCOV-only `php` image. The
`make scan` job runs
the project's Docker-backed local scanner target on the full PR history.

## CI post-merge (`ci-post-merge.yml`)

**Triggers:** push to `master` or `develop`. Lighter sanity after merge:
validate, unit/integration coverage, Codecov, and SonarQube.

## Release flow (`release.yml`)

**Trigger:** push of a tag matching `v*.*.*`. The first gate accepts only stable
SemVer tags of the form `vMAJOR.MINOR.PATCH` with no leading zeros; a broad
GitHub tag trigger alone is not version validation. Runs are not cancelled.

```mermaid
flowchart TD
    Tag[Push v*.*.* tag] --> SmokeJob[Read-only consumer smoke job]
    SmokeJob --> Version{Valid stable SemVer tag?}
    Version -->|no| Stop[Fail release]
    Version -->|yes| Master{Tag commit is reachable from origin/master?}
    Master -->|no| Stop[Fail release]
    Master -->|yes| Metadata{Tag matches PackageInfo version?}
    Metadata -->|no| Stop
    Metadata -->|yes| Consumer[Smoke current CrawlerX and JavMeta DTO classes]
    Consumer -->|pass| Setup[Write-capable release job: build PHP and install dependencies]
    Setup --> Quality[Composer validate, lint, PHPUnit coverage]
    Quality --> Trivy[Scan filesystem and PHP Docker image with Trivy]
    Trivy --> SARIF[Upload filesystem SARIF]
    SARIF --> SBOM[Generate SPDX JSON SBOM]
    SBOM --> GHRelease[Create GitHub Release with generated notes and SBOM]
```

The workflow fails if the version is invalid or the tag is not on
`origin/master`. It is therefore the publication path — the tag itself is the
release trigger. Pre-release tags are not published by this stable release
workflow. The read-only consumer job must pass before the write-capable release
job starts, so consumer PHP source does not execute with release permissions.
It checks selected consumer source behavior against this DTO checkout. It does
not resolve the consumers' Composer version constraints or run their full test
suites. Check those constraints separately when choosing a release version.

## Other workflows

| Workflow | Trigger | Flow / result |
| --- | --- | --- |
| `codeql.yml` | Push/PR on `master` or `develop`; Monday 06:00 UTC | Checkout → initialize CodeQL for GitHub Actions only → analyze and publish security results. |
| `consumer-smoke.yml` | Daily 03:00 UTC | Check out DTO `develop` and current CrawlerX/JavMeta `develop`; run selected real consumer DTO hydration and serialization checks. This does not run on PRs. |
| `commitlint.yml` | PR opened, edited, synchronized, reopened | Checkout full history → validate every PR commit against `.github/commitlint.config.mjs`. |
| `semantic-pr.yml` | PR opened, edited, synchronized | Validate PR title type and require an uppercase first subject character. |
| `pr-labeler.yml` | PR opened, synchronized, reopened | Checkout → apply labels from `.github/labeler.yml` based on changed paths. |
| `link-check.yml` | Monday 04:00 UTC; manual | Checkout → Lychee checks Markdown links, excluding `vendor`, Packagist, Codecov, and mail links. |
| `scorecard.yml` | Push to `develop`; Monday 00:00 UTC; manual | Checkout full history → OpenSSF Scorecard → upload SARIF. |
| `stale.yml` | Daily 01:00 UTC; manual | Mark issues/PRs stale after 60 inactive days; close 14 days later, except pinned/security/dependencies. |
| `workflow-audit.yml` | `.github/**` changes on push/PR; Monday 03:00 UTC; manual | Runs independent jobs: Actionlint checks workflow syntax and Zizmor scans workflow security, then uploads Zizmor SARIF when produced. |

## Scheduled maintenance timeline

All cron expressions use UTC, not the runner's local timezone.

```mermaid
gantt
    title Scheduled workflows (UTC)
    dateFormat  HH:mm
    axisFormat  %H:%M
    section Monday
    OpenSSF Scorecard      :milestone, 00:00, 0m
    Stale (also daily)     :milestone, 01:00, 0m
    Consumer smoke         :milestone, 03:00, 0m
    Workflow audit         :milestone, 03:00, 0m
    Link check             :milestone, 04:00, 0m
    CodeQL                 :milestone, 06:00, 0m
```

## Notes

- All jobs use GitHub-hosted `ubuntu-latest`. There is no self-hosted runner pool
  and no local `.github/actions/self-hosted-prepare` composite.
- Secret scanning has two layers: GitHub Secret Scanning and Push Protection
  detect or block supported secrets at GitHub, while CI scans the checked-out
  Git history with the MIT-licensed Gitleaks OSS CLI. GitHub Secret Scanning
  and Push Protection are enabled in the repository security settings; they
  are not controlled by a workflow file.
- Local `make sonar` sends results only to the on-demand Shared Docker SonarQube
  Community Build container and keeps them in its shared named volumes. Pull-request and
  post-merge GitHub Actions use the `SONAR_TOKEN` repository secret to send
  analysis to `https://sonarcloud.io`; local commands never read that secret.
- The coverage jobs upload merged reports to Codecov and provide them to the
  Sonar analysis that runs in the same CI workflow.
- Release is tag-driven, but its `origin/master` ancestry gate prevents a tag
  from publishing a commit that is not on the production branch.
