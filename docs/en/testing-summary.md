# 🧪 Automated Tests

The filter ships with unit/integration (PHPUnit) and browser acceptance (Behat) tests, executed
on every CI push against the full Moodle 4.5 → 5.3 matrix (PostgreSQL & MariaDB).

### PHPUnit — Unit & Integration Tests

| Test file | Cases |
|-----------|------:|
| `filter_test.php` | 45 |
| `escaping_test.php` | 6 |
| `install_test.php` | 1 |
| **Total** | **52** |

```bash
vendor/bin/phpunit --testsuite filter_playerhud
```

**Overall line coverage** (PHPUnit + Xdebug): **91%**.

### Behat — Acceptance Tests

| Feature file | Scenarios |
|--------------|----------:|
| `filter_playerhud_badges.feature` | 1 |
| `filter_playerhud_modals.feature` | 6 |
| **Total** | **7** |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@filter_playerhud --profile=chrome
```

[Full test-by-test breakdown and coverage table →]({{ '/testing.html' | relative_url }})
