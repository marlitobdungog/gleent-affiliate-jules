# Gleent Affiliate QA environment

Run these commands from the repository root. Use Docker Compose 2.24.4 or newer and OpenSSL. In Gleent Affiliate Dev, the managed Docker endpoint is `unix:///run/codex-docker/docker.sock`. Use `export DOCKER_HOST=unix:///run/codex-docker/docker.sock` there if the default endpoint is inaccessible. The host frontend checks also need Node.js and npm. The frontend image builds with Node.js 22 and the backend image uses PHP 8.4 with Composer.

```bash
bash scripts/test-environment.sh start
bash scripts/test-environment.sh reset   # First run, or to discard QA database changes
curl --fail --silent http://localhost:8090/up
```

The QA application listens on loopback at `http://localhost:8090` on the machine running Docker. `start` creates a private `.env.qa` with a generated Laravel key on the first run and preserves the existing QA database on later runs. `stop` removes the QA containers and network and retains the database volume. The repository's standard development stack uses port 8089.

Compose uses the `gleent-affiliate-qa` project, the `gleent_affiliate_qa` network, and the `gleent-affiliate-qa_mysql_data` volume. MySQL has no published host port. Within that server, the app uses `gleent_affiliate` and PHPUnit uses `gleent_affiliate_test`. The QA script uses these project settings for every command.

## Fixtures and reset

`reset` drops and recreates the QA **application** tables and seeds a fresh dataset. Run it only when the QA application data can be discarded. It resets database-backed sessions. To also discard files uploaded during QA, run `stop`, `start`, and then `reset`. The container stores uploaded data and seeded marketing files on its local filesystem.

| Account | Login page | Fixture |
| --- | --- | --- |
| `admin@example.com` | `/admin/login` | Primary administrator |
| `alice@example.com` | `/partner/login` | Active, percentage-based commission |
| `charlie@example.com` | `/partner/login` | Active, fixed commission |

The administrator and both seeded partner accounts use the synthetic password `password123`. The partner fixtures are already verified. The fixture also includes an inactive partner, active SprintHR and an inactive QA product, applications at several review stages, referrals from new to closed-won, open and won deals, commission estimates, sample payout history, and placeholder marketing assets. After reset, use the administrator to check Products, Applications, Referrals, Commissions, and Payouts. Use a fresh synthetic email for the registration and approval flow.

For GA-9, set a synthetic partner's rate to 10% and mark a ₱50,000 deal **Closed Won** in the admin Deals page. Both portals should show a ₱5,000 estimate without counting it as earned or payable. In the deal actions menu, use **Confirm first payment** only after dummy cash is received or dummy funds clear. Confirming ₱10,000 should replace the estimate with one ₱1,000 commission. That commission enters the **For Payout** queue if it meets the configured minimum. Neither portal assigns a payout date. Run `bash scripts/test-environment.sh test --filter=FirstClearedDealPaymentTest` to check replay, later installments, rounding, and the payout minimum.

## Automated checks

```bash
npm ci
npm run typecheck
npm run build
bash scripts/test-environment.sh test
```

The test command selects the automated schema inside the QA project. PHPUnit runs its own migrations and fixtures on that schema. The command supplies the fixed local URLs expected by the test assertions, independent of the app listening on port 8090. For GA-13, run `bash scripts/test-environment.sh test --filter=test_partner_analytics_aggregates_clicks_and_unique_visitors_across_links`.

## External dependencies

- Image builds download Docker Hub base images and packages from Debian, npm, Packagist, and upstream Composer distribution hosts. When `CODEX_PROXY_CERT` points to a readable Cloud proxy CA, the script mounts it as a build secret for Composer and npm. A successful build lets the QA stack run with its own MySQL instance.
- Live SprintHR lead capture and CRM stage sync require staging services and their respective shared tokens. The QA stack leaves those tokens empty. Seeded marketing downloads are synthetic local files. QA uses the log mailer. Read verification and reset messages for synthetic accounts in the QA backend container at `storage/logs/laravel.log`.
