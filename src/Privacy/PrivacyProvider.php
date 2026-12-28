<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Privacy;

use context;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use LogicException;
use Middag\Framework\Privacy\PersonalData;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Privacy\Contract\PrivacyProviderInterface;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;
use Middag\Moodle\Runtime\Kernel;
use Throwable;
use Traversable;

/**
 * The delegate behind a plugin's `classes/privacy/provider.php`.
 *
 * Moodle calls static methods of the plugin's provider class, whose signatures
 * are fixed. Each of them passes the plugin's own `Kernel` class and its
 * arguments to the method of the same name here (the `core_user_data_provider`
 * and the `core_userlist_provider` methods), so every plugin reads its
 * own container and no other. The delegate builds no kernel, holds no query
 * and no business rule: it calls the one {@see PrivacyRepositoryInterface}
 * first, then every {@see PrivacyProviderInterface} the tagged iterator
 * yields, in its order, and then the places of personal data of the framework
 * ({@see PersonalData}), for the user context of the person.
 *
 * A throwable from the repository or from a provider is logged without
 * personal data and rethrown unchanged, so Moodle's privacy manager reports
 * the component as failed. The remaining providers do not run. Every
 * operation is idempotent, so an admin repeating a failed request finishes it.
 *
 * @api
 */
final class PrivacyProvider
{
    /** The tag of the plugin's privacy providers. */
    public const string PROVIDER_TAG = 'privacy.provider';

    /** The `@internal` service that holds the tagged providers, readable through the kernel. */
    public const string PROVIDERS_ID = 'middag.privacy_providers';

    /**
     * Add the tables the plugin declares to Moodle's metadata collection.
     *
     * Runs no repository and no provider: Moodle asks for metadata on pages
     * that run no composition, and the descriptors are plain data. The
     * library keeps no registry of its own.
     *
     * @param array<string, array{fields: array<string, string>, summary: string}> $tables table name to its field => lang-string key map and the lang-string key of the summary
     */
    public static function metadata(collection $collection, array $tables): collection
    {
        foreach ($tables as $table => $descriptor) {
            $collection->add_database_table($table, $descriptor['fields'], $descriptor['summary']);
        }

        return $collection;
    }

    /**
     * @param class-string<Kernel> $kernelClass
     */
    public static function get_contexts_for_userid(string $kernelClass, int $userid): contextlist
    {
        $contextlist = new contextlist();

        self::run(
            $kernelClass,
            'get_contexts_for_userid',
            static function (PrivacyProviderInterface|PrivacyRepositoryInterface $target) use ($userid, $contextlist): void {
                $target->addContextsForUserid($userid, $contextlist);
            },
        );

        $places = self::places($kernelClass);

        if ($places->any()) {
            $contextlist->add_user_context($userid);
        }

        return $contextlist;
    }

    /**
     * @param class-string<Kernel> $kernelClass
     */
    public static function export_user_data(string $kernelClass, approved_contextlist $contextlist): void
    {
        self::run(
            $kernelClass,
            'export_user_data',
            static function (PrivacyProviderInterface|PrivacyRepositoryInterface $target) use ($contextlist): void {
                $target->exportUserData($contextlist);
            },
        );

        $places = self::places($kernelClass);

        if (!$places->any()) {
            return;
        }

        $userid = (int) $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (PersonalPlaces::personOf($context) === $userid) {
                $places->export($userid, $context);
            }
        }
    }

    /**
     * @param class-string<Kernel> $kernelClass
     */
    public static function delete_data_for_all_users_in_context(string $kernelClass, context $context): void
    {
        self::run(
            $kernelClass,
            'delete_data_for_all_users_in_context',
            static function (PrivacyProviderInterface|PrivacyRepositoryInterface $target) use ($context): void {
                // Moodle's privacy contract types $context as the deprecated global
                // \context, which is the core\context class at runtime; phpstan's
                // stubs treat the alias as a distinct type.
                // @phpstan-ignore argument.type
                $target->deleteDataForAllUsersInContext($context);
            },
        );

        $person = PersonalPlaces::personOf($context);

        if ($person !== null) {
            self::places($kernelClass)->erase($person);
        }
    }

    /**
     * @param class-string<Kernel> $kernelClass
     */
    public static function delete_data_for_user(string $kernelClass, approved_contextlist $contextlist): void
    {
        self::run(
            $kernelClass,
            'delete_data_for_user',
            static function (PrivacyProviderInterface|PrivacyRepositoryInterface $target) use ($contextlist): void {
                $target->deleteDataForUser($contextlist);
            },
        );

        $places = self::places($kernelClass);

        if (!$places->any()) {
            return;
        }

        $userid = (int) $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (PersonalPlaces::personOf($context) === $userid) {
                $places->erase($userid);
            }
        }
    }

    /**
     * @param class-string<Kernel> $kernelClass
     */
    public static function get_users_in_context(string $kernelClass, userlist $userlist): void
    {
        self::run(
            $kernelClass,
            'get_users_in_context',
            static function (PrivacyProviderInterface|PrivacyRepositoryInterface $target) use ($userlist): void {
                $target->addUsersInContext($userlist);
            },
        );

        if (self::places($kernelClass)->any()) {
            $person = PersonalPlaces::personOf($userlist->get_context());

            if ($person !== null) {
                $userlist->add_user($person);
            }
        }
    }

    /**
     * @param class-string<Kernel> $kernelClass
     */
    public static function delete_data_for_users(string $kernelClass, approved_userlist $userlist): void
    {
        self::run(
            $kernelClass,
            'delete_data_for_users',
            static function (PrivacyProviderInterface|PrivacyRepositoryInterface $target) use ($userlist): void {
                $target->deleteDataForUsers($userlist);
            },
        );

        $places = self::places($kernelClass);

        if (!$places->any()) {
            return;
        }

        $person = PersonalPlaces::personOf($userlist->get_context());

        if ($person !== null && in_array($person, array_map('intval', $userlist->get_userids()), true)) {
            $places->erase($person);
        }
    }

    /**
     * @param class-string<Kernel> $kernelClass
     */
    private static function places(string $kernelClass): PersonalPlaces
    {
        return new PersonalPlaces($kernelClass::get(PersonalData::class));
    }

    /**
     * Call the repository, then each provider in iterator order.
     *
     * @param class-string<Kernel>                                                $kernelClass
     * @param callable(PrivacyProviderInterface|PrivacyRepositoryInterface): void $call
     */
    private static function run(string $kernelClass, string $operation, callable $call): void
    {
        $current = PrivacyRepositoryInterface::class;

        try {
            $call($kernelClass::get(PrivacyRepositoryInterface::class));

            $providers = $kernelClass::get(self::PROVIDERS_ID);

            if (!$providers instanceof Traversable) {
                throw new LogicException(sprintf('The service "%s" of %s is not iterable.', self::PROVIDERS_ID, $kernelClass));
            }

            foreach ($providers as $id => $provider) {
                $current = (string) $id;

                if (!$provider instanceof PrivacyProviderInterface) {
                    throw new LogicException(sprintf('The service "%s" is tagged "%s" but is not a %s.', $current, self::PROVIDER_TAG, PrivacyProviderInterface::class));
                }

                $call($provider);
            }
        } catch (KernelBootException $bootFailure) {
            // The kernel logged the failed boot once; the callback only rethrows it.
            throw $bootFailure;
        } catch (Throwable $throwable) {
            // The record carries no user id, no context id and no exported value.
            try {
                // The log writes only the message: what failed goes in it.
                $kernelClass::errorLogger()->error(sprintf('Privacy operation "%s" failed in the provider "%s".', $operation, $current), [
                    'operation' => $operation,
                    'provider' => $current,
                    'exception' => $throwable,
                ]);
            } catch (Throwable) {
                // A logger that fails never replaces the failure being reported.
            }

            throw $throwable;
        }
    }
}
