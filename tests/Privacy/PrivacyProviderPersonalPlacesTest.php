<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy;

use core\context;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use Middag\Framework\Privacy\PlaceFailedException;
use Middag\Moodle\Privacy\PersonalPlaces;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\SpyFailingPlace;
use Middag\Moodle\Tests\Privacy\Fixture\SpyPlace;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The places of personal data are reached through the user context of the person.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[CoversClass(PersonalPlaces::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderPersonalPlacesTest extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina', [], static function (ContainerBuilder $builder): void {
            $builder->register(SpyFailingPlace::class, SpyFailingPlace::class)->setAutoconfigured(true);
            $builder->register(SpyPlace::class, SpyPlace::class)->setAutoconfigured(true);
        });
    }

    #[Test]
    public function theUserContextIsNamedAndItsUser(): void
    {
        self::assertSame([42], PrivacyProvider::get_contexts_for_userid(PluginAKernel::class, 42)->userContexts);

        $list = new userlist();
        $list->context = $this->userContext(42);
        PrivacyProvider::get_users_in_context(PluginAKernel::class, $list);

        self::assertSame([42], $list->added);
    }

    #[Test]
    public function everyPlaceIsExportedAlsoAfterOneThatFails(): void
    {
        try {
            PrivacyProvider::export_user_data(PluginAKernel::class, new approved_contextlist([$this->userContext(42)], 42));
            self::fail('the failure of a place must reach Moodle');
        } catch (PlaceFailedException) {
        }

        self::assertSame([['person' => 42, 'photo' => 'file-1']], $GLOBALS['__middag_test_privacy_data']['42/personaldata/spy.place/1']);
        self::assertSame('bytes', $GLOBALS['__middag_test_privacy_files']['42/personaldata/spy.place/file-1']);
    }

    #[Test]
    public function everyKindOfDeletionErasesThePersonInEveryPlace(): void
    {
        $users = new approved_userlist();
        $users->context = $this->userContext(7);
        $users->userids = [7];
        $deletions = [
            static fn () => PrivacyProvider::delete_data_for_user(PluginAKernel::class, new approved_contextlist([self::context(42)], 42)),
            fn () => PrivacyProvider::delete_data_for_all_users_in_context(PluginAKernel::class, $this->userContext(5)),
            static fn () => PrivacyProvider::delete_data_for_users(PluginAKernel::class, $users),
        ];

        foreach ($deletions as $deletion) {
            try {
                $deletion();
                self::fail('the failure of a place must reach Moodle');
            } catch (PlaceFailedException) {
            }
        }

        self::assertSame([42, 5, 7], SpyPlace::$erased);
    }

    #[Test]
    public function anotherContextReachesNoPlace(): void
    {
        $context = new context(9);
        $context->contextlevel = 50;
        $context->instanceid = 9;

        PrivacyProvider::delete_data_for_all_users_in_context(PluginAKernel::class, $context);

        self::assertSame([], SpyPlace::$erased);
    }

    private function userContext(int $userid): context
    {
        return self::context($userid);
    }

    private static function context(int $userid): context
    {
        $context = new context($userid);
        $context->contextlevel = CONTEXT_USER;
        $context->instanceid = $userid;

        return $context;
    }
}
