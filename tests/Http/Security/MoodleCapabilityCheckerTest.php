<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security;

use core\context;
use Middag\Framework\Http\Auth\CapabilityReference;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Auth\DeclarationScope;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Http\Security\Fixture\SecurityTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Throwable;

/**
 * The capability strategy: the plugin's map, the framework's scope rule and
 * Moodle's `has_capability()`; whatever it cannot evaluate is denied.
 *
 * @internal
 */
#[CoversClass(MoodleCapabilityChecker::class)]
final class MoodleCapabilityCheckerTest extends SecurityTestCase
{
    #[Test]
    public function aKeyIsDeclaredWhenTheMapHasIt(): void
    {
        $checker = new MoodleCapabilityChecker(new MoodleCapabilityMap(['orders.manage' => 'local/shop:manageorders']));

        self::assertTrue($checker->declares('orders.manage'));
        self::assertFalse($checker->declares('orders.delete'));
    }

    #[Test]
    public function aMappedKeyIsCheckedAtTheResolvedScope(): void
    {
        $checker = $this->checker();
        $GLOBALS['__middag_test_has_capability'] = true;

        self::assertTrue($checker->isGranted(CapabilityRequirement::from('orders.manage', ['contextlevel' => 'course', 'instanceid' => 5])));
        self::assertSame('local/shop:manageorders', $GLOBALS['__middag_test_last_capability']);

        // The declaration scope of #[Auth] is used when nothing else states one.
        self::assertTrue($checker->isGranted(CapabilityRequirement::from('orders.manage')->withDeclarationScope(new DeclarationScope('module', 9))));

        // A definition class is built and its own key and scope are read.
        self::assertTrue($checker->isGranted(new CapabilityRequirement(definitionClass: ManageOrdersDefinition::class)));
        self::assertSame('local/shop:manageorders', $GLOBALS['__middag_test_last_capability']);

        // Moodle answers: a refusal of has_capability() is a refusal.
        $GLOBALS['__middag_test_has_capability'] = false;
        self::assertFalse($checker->isGranted(CapabilityRequirement::from('orders.manage')));
    }

    #[Test]
    public function whatItCannotEvaluateIsDenied(): void
    {
        $checker = $this->checker();
        $GLOBALS['__middag_test_has_capability'] = true;
        $GLOBALS['__middag_test_context_missing_ids'] = [404];
        $GLOBALS['__middag_test_undefined_capabilities'] = ['local/shop:gone'];

        $denied = [
            'null scope (instance without a level)' => CapabilityRequirement::from('orders.manage', ['instanceid' => 5]),
            'not a Moodle level' => CapabilityRequirement::from('orders.manage', ['contextlevel' => 'tenant', 'instanceid' => 1]),
            'missing course' => CapabilityRequirement::from('orders.manage', ['contextlevel' => 'course', 'instanceid' => 404]),
            'missing module' => CapabilityRequirement::from('orders.manage', ['contextlevel' => 'module', 'instanceid' => 404]),
            'missing category' => CapabilityRequirement::from('orders.manage', ['contextlevel' => 'coursecat', 'instanceid' => 404]),
            'missing block' => CapabilityRequirement::from('orders.manage', ['contextlevel' => 'block', 'instanceid' => 404]),
            'missing user' => CapabilityRequirement::from('orders.manage', ['contextlevel' => 'user', 'instanceid' => 404]),
            'unmapped key' => CapabilityRequirement::from('orders.refund'),
            'capability unknown to the site' => CapabilityRequirement::from('orders.archive'),
            'definition class that cannot be built' => new CapabilityRequirement(definitionClass: UnbuildableDefinition::class),
        ];

        foreach ($denied as $case => $requirement) {
            $GLOBALS['__middag_test_capabilities_asked'] = [];

            try {
                self::assertFalse($checker->isGranted($requirement), $case);
            } catch (Throwable $throwable) {
                self::fail(sprintf('%s threw %s instead of denying.', $case, $throwable::class));
            }

            self::assertSame([], $GLOBALS['__middag_test_capabilities_asked'], $case . ': has_capability() was asked');
        }
    }

    #[Test]
    public function aFailureOfHasCapabilityIsDenied(): void
    {
        $checker = $this->checker();
        $GLOBALS['__middag_test_capabilities_asked'] = [];
        $GLOBALS['__middag_test_throw_has_capability'] = true;

        try {
            self::assertFalse($checker->isGranted(CapabilityRequirement::from('orders.manage')));
            self::assertSame(['local/shop:manageorders'], $GLOBALS['__middag_test_capabilities_asked']);
        } finally {
            unset($GLOBALS['__middag_test_throw_has_capability'], $GLOBALS['__middag_test_capabilities_asked']);
        }
    }

    #[Test]
    public function anUnmappedKeyIsLoggedWithTheKeyOnly(): void
    {
        RecordingLogger::$records = [];
        $checker = $this->checker(new RecordingLogger());
        $GLOBALS['__middag_test_has_capability'] = true;
        $GLOBALS['__middag_test_undefined_capabilities'] = ['local/shop:gone'];

        self::assertFalse($checker->isGranted(CapabilityRequirement::from('orders.refund', ['contextlevel' => 'course', 'instanceid' => 7])));

        self::assertCount(1, RecordingLogger::$records);
        self::assertSame(LogLevel::WARNING, RecordingLogger::$records[0]['level']);
        self::assertSame(['key' => 'orders.refund'], RecordingLogger::$records[0]['context'], 'the key, never the user or the scope');
        self::assertStringContainsString('{key}', RecordingLogger::$records[0]['message']);

        // A mapped key logs nothing, granted or not; neither does a capability
        // the site does not define, which is the site's state, not a map gap.
        self::assertTrue($checker->isGranted(CapabilityRequirement::from('orders.manage')));
        self::assertFalse($checker->isGranted(CapabilityRequirement::from('orders.archive')));
        self::assertCount(1, RecordingLogger::$records);

        RecordingLogger::$records = [];
    }

    private function checker(?LoggerInterface $logger = null): MoodleCapabilityChecker
    {
        return new MoodleCapabilityChecker(new MoodleCapabilityMap([
            'orders.manage' => 'local/shop:manageorders',
            'orders.archive' => 'local/shop:gone',
        ]), $logger);
    }
}

/**
 * @internal
 */
final class ManageOrdersDefinition implements CapabilityDefinitionInterface
{
    public function capabilityReference(): CapabilityReference
    {
        return new CapabilityReference('orders.manage');
    }

    public function capabilityOptions(): array
    {
        return ['contextlevel' => 'system'];
    }
}

/**
 * @internal
 */
final readonly class UnbuildableDefinition implements CapabilityDefinitionInterface
{
    public function __construct(private context $context) {}

    public function capabilityReference(): CapabilityReference
    {
        return new CapabilityReference('orders.manage');
    }

    public function capabilityOptions(): array
    {
        return ['contextlevel' => 'system', 'context' => $this->context];
    }
}
