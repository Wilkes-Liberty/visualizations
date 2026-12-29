# Contributing to Visualizations

Development takes place on [GitHub](https://github.com/Wilkes-Liberty/visualizations)
and maintainers mirror the development branch and release tags to Drupal.org for packaging.

Search the [Drupal.org issue queue](https://git.drupalcode.org/project/visualizations/-/work_items)
before reporting a bug or proposing a feature. Include the Drupal, PHP and
module versions, steps to reproduce and the expected result. Report suspected
vulnerabilities privately through the project's confidential reporting link.
Keep credentials, user data and private site details out of reports.

## Submit a change

1. Start from the latest `1.x` and use a topic branch referencing the issue.
2. Follow [Drupal coding standards](https://www.drupal.org/docs/develop/standards).
   Cover changed behavior with a regression test. Check permissions, cache
   invalidation and keyboard access where relevant.
3. From a Drupal development installation with Coder and core-dev, run
   the following checks with the test database and base URL configured.

   ```sh
   module=web/modules/contrib/visualizations
   vendor/bin/phpcs --standard=Drupal,DrupalPractice --extensions=php,module,inc,install,test,profile,theme,yml "$module"
   vendor/bin/phpunit -c web/core/phpunit.xml.dist "$module/tests/src"
   node --test "$module/modules/visualizations_providers/tests/js/viewer.test.mjs"
   node --test "$module/tests/modules/visualizations_lifecycle_test/tests/js/lifecycle.test.mjs"
   ```

   For a full qualification lab, including optional integrations when
   Composer can resolve them, use the scripts under `tests/harness`:

   ```sh
   tests/harness/prepare-lab.sh d11 --install-site
   tests/harness/run-phpunit.sh d11
   tests/harness/prepare-lab.sh d103
   tests/harness/run-phpunit.sh d103
   tests/harness/run-upgrade.sh d11
   tests/harness/run-playwright.sh d11
   ```

4. Open a pull request against `1.x`. Link the Drupal.org issue, explain
   the change and record what you tested. Include upgrade steps for changes
   to saved configuration. Drupal.org runs the full module pipeline.

## Verification and mirroring

GitHub handles pull request review and repository policy. Drupal.org runs
the module tests and coding standards checks. For a pull request, link
the Drupal.org pipeline for the same commit or record which checks remain
outstanding. A passing run on an earlier commit does not cover a new change.

After an approved merge, fetch the current GitHub branch and push only the
reviewed commit to the corresponding Drupal.org branch. Check for divergence
first. Stop if the update would require a force push. Confirm both branch
tips match and inspect the Drupal.org pipeline for that revision before
packaging. Publish release tags separately.
