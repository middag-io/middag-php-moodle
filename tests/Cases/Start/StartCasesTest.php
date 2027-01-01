<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Start;

use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\Composition;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Middag\Moodle\Tests\Cases\Host\PluginApplication;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/** @internal */
final class StartCasesTest extends MoodleTestCase
{
    private ?StartAdapter $start = null;

    protected function tearDown(): void
    {
        $this->start?->remove();
        parent::tearDown();
    }

    #[Test]
    public function whatTheCompositionSaysAfterTheStartIsNotRead(): void
    {
        $application = new PluginApplication($this->project->directory, ['environment' => 'prod']);
        $container = $application->container();

        Composition::$adjust = static fn (ContainerBuilder $builder): Definition => $builder->register('mailer', stdClass::class)->setPublic(true);
        $application->kernel::init();

        self::assertSame($container, $application->container());
        self::assertFalse($application->container()->has('mailer'));
    }

    protected static function set(): string
    {
        return 'start';
    }

    protected static function known(): array
    {
        return [
            'a05' => new Known(Outcome::Fails, 'Step 1 passes: the details are hidden. In step 2 nobody says the environment, and by decision a site of Moodle that says none is production.', [2 => ['started', 'errors']]),
            'a06' => new Known(Outcome::Fails, 'By decision, a word that nobody knows is production, with the details hidden.', [1 => ['started', 'errors']]),
            'a07' => new Known(Outcome::NotHere, 'The debug of Moodle does not stop a plugin. Step 2 passes.', [1 => ['started', 'errors']]),
            'a10' => new Known(Outcome::Missing, 'Nobody runs step 2: the library has no call that adds a part after the start, so nothing refuses one. What the composition says later is not read: see the test above.', notRun: [2]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): StartAdapter
    {
        return $this->start = new StartAdapter();
    }
}
