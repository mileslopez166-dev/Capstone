# Deployment Readiness Review

Updated December 20, 2026 after deployment preparation.

**Local release changes and checks are complete. Build and run the actual containers in CI and staging before production.** This report records local verification of the First, Second and Third Change release and its deployment adjustments. Consult the corresponding GitHub commit, pull request and workflow for the current push, merge and CI status; a successful push alone does not establish live deployment.

## Completed adjustments and evidence

| Area | Adjustment | Verification |
| --- | --- | --- |
| PHP application | Updated to Laravel 13.48 with PHP 8.3 as the minimum; updated compatible Composer dependencies and required extensions | 512 Laravel tests passed, with 13,843 assertions; strict Composer validation and production platform requirements passed on PHP 8.3.38 |
| PHP dependencies | Replaced affected locked dependencies without suppressing advisories | Full and production-only locked Composer audits report zero known advisories |
| Frontend | Updated Vite, its Laravel integration and compatible npm dependencies | Production build passed; npm audit reports zero known vulnerabilities |
| ML runtime | Added a complete hash-verified runtime lock; retained scikit-learn 1.9.1 for existing model compatibility | 19 Python tests passed; the existing baseline artifact loaded and predicted successfully; pip-audit reports zero known vulnerabilities across 24 pinned runtime dependencies |
| Interfaces | Rechecked new learning screens and password recovery with rebuilt assets | 18 learning-interface cases and 24 recovery-page cases passed |
| Release ordering | Added a one-shot release service; web and new queue services wait for it | Compose configuration validation and release behavior tests passed |
| Shared-file permissions | Cache preparation, the release command and queue workers run as the same `www-data` account used by web requests | Shell syntax passed; CI checks cache ownership in the built image |
| Database preservation | Preparation enters maintenance, acquires a database release lock, makes a private MySQL SQL backup and applies migrations | Failure tests keep maintenance enabled; a real local MySQL dump was created and checked without changing application rows |
| Application key | Existing key is required; preflight validates available encrypted identity samples | Changed-key test fails without modifying encrypted records |
| Credentials | Separate ML keys and authenticated health verify both credentials; default administrator creation is disabled | Missing/incorrect/shared-key cases covered; preflight rejects the legacy default administrator password without changing accounts |
| Health checks | Added minimal public application health and schema checks; retained private ML service | Tests cover current/pending schema; Compose dependency configuration validates |
| Build contents | Excluded runtime storage, backups, credentials, datasets and manuscript packages from image contexts | Ignore rules reviewed; image execution remains for CI/staging |
| CI | Added PHP/Python tests and audits plus isolated Compose release checks | Workflow added; remote execution pending |

Zero reported advisories describe checked versions and advisory databases on the review date. They do not certify the application, container base images or server configuration as free of vulnerabilities.

## Remaining deployment steps

Follow [Deployment Preparation Guide](deployment-preparation-guide.md) for environment and rollout instructions.

1. Prepare a complete release commit containing the required application files, migrations, lockfiles and deployment files. Exclude credentials, local artifacts and unrelated manuscript packages.
2. Run the new GitHub workflow and require its container job to pass. Docker's engine is unavailable here, so actual images, Linux runtime and the Compose release sequence have not been executed locally.
3. In isolated staging, retain the existing key and intended persistent volumes. Configure both private ML keys, the existing administrator email and working SMTP settings. Never use the CI fixture values.
4. Stop the old queue worker and let active requests/jobs finish before replacing the release. Preserve independent database, storage and key backups. The automatic SQL backup is an additional safeguard on the application volume.
5. Verify actual inbox delivery, existing-account login, teacher assessment creation, student submission/results, rankings, rewards, private identities, worksheet PDFs and authenticated ML prediction/administration in staging. CI's mail sink tests SMTP transport only.
6. Roll out to production after these checks pass. Keep research validation, approved content mapping and teacher-owned practice-bank setup separate from software verification.

## Audit history

Before remediation, the December 19 full audit contained **166 advisory entries across 20 packages**, and the December 20 production-only audit contained **160 entries across 18 packages**. The earlier total of 70 was a counting error caused by treating some JSON objects as single advisory entries. These are historical findings; final locked audits after dependency updates report **zero**. FPDF was not flagged in either audit.

The first remote CI audit subsequently identified two Carbon advisories missing from the local audit response. Carbon was updated from 3.14.2 to 3.16.0, with its required time polyfill. This discrepancy is why the remote audit and actual image checks are required before promoting the release; a local zero-advisory response alone is insufficient.

## Local verification records

| Record | Local path |
| --- | --- |
| Application tests | `storage/logs/deployment-full-tests.log` |
| Python tests | `storage/logs/deployment-python-tests.log` |
| Learning browser checks | `storage/logs/deployment-learning-browser.log` |
| Recovery browser checks | `storage/logs/deployment-recovery-browser.log` |
| Full Composer audit | `storage/logs/deployment-composer-audit-full-after.json` |
| Production Composer audit | `storage/logs/deployment-composer-audit-production-after.json` |
| npm audit | `storage/logs/deployment-npm-audit-after.json` |
| Pinned Python audit | `storage/logs/deployment-python-lock-audit.json` |
| Production build | `storage/logs/deployment-assets.log` |

Records are local artifacts excluded from production images. The workflow is [deployment-checks.yml](../.github/workflows/deployment-checks.yml); release configuration is in [compose.yaml](../compose.yaml), [Dockerfile](../Dockerfile) and [entrypoint.sh](../docker/entrypoint.sh).
