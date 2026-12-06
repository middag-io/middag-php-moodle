<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Middag\Moodle\Support\DiBridgeSupport;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Base of the kernel tests: each runs in its own process, under the
 * `PHPUNIT_TEST` flag Moodle's PHPUnit sets, with every kernel slot empty.
 */
abstract class KernelTestCase extends TestCase
{
    protected function setUp(): void
    {
        if ($this->runsWithoutTestFlag()) {
            return;
        }

        if (!\defined('PHPUNIT_TEST')) {
            \define('PHPUNIT_TEST', true);
        }

        global $CFG;
        $CFG ??= new stdClass();
        $CFG->wwwroot = 'https://moodle.example';
        // The Inertia configuration of a product reads the code root.
        $CFG->dirroot ??= '/var/www/moodle';

        FixtureComposition::reset();
        ProductAKernel::resetAll();
        DiBridgeSupport::reset();
    }

    protected function tearDown(): void
    {
        if ($this->runsWithoutTestFlag()) {
            return;
        }

        ProductAKernel::resetAll();
        FixtureComposition::reset();
        DiBridgeSupport::reset();
    }

    /** A test that proves the behaviour outside a test run defines no flag. */
    protected function runsWithoutTestFlag(): bool
    {
        return false;
    }
}
