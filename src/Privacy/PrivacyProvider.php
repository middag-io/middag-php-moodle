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
use Middag\Framework\Privacy\PlaceFailedException;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Privacy\Contract\PrivacyProviderInterface;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;
use Middag\Moodle\Runtime\Kernel;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Throwable;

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
 * A throwable from the repository, a provider or a place is logged without
 * personal data and does not stop the others. The first one is thrown again,
 * unchanged, after every one was asked, so Moodle's privacy manager reports
 * the component as failed. Every operation is idempotent, so an admin
 * repeating a failed request finishes it.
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
            static function () use ($userid, $contextlist): void {
                $contextlist->add_user_context($userid);
            },
        );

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
            static function (PersonalPlaces $places) use ($contextlist): void {
                $userid = (int) $contextlist->get_user()->id;

                foreach ($contextlist->get_contexts() as $context) {
                    if (PersonalPlaces::personOf($context) === $userid) {
                        $places->export($userid, $context);
                    }
                }
            },
        );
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
            static function (PersonalPlaces $places) use ($context): void {
                $person = PersonalPlaces::personOf($context);

                if ($person !== null) {
                    $places->erase($person);
                }
            },
        );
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
            static function (PersonalPlaces $places) use ($contextlist): void {
                $userid = (int) $contextlist->get_user()->id;

                foreach ($contextlist->get_contexts() as $context) {
                    if (PersonalPlaces::personOf($context) === $userid) {
                        $places->erase($userid);
                    }
                }
            },
        );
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
            static function () use ($userlist): void {
                $person = PersonalPlaces::personOf($userlist->get_context());

                if ($person !== null) {
                    $userlist->add_user($person);
                }
            },
        );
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
            static function (PersonalPlaces $places) use ($userlist): void {
                $person = PersonalPlaces::personOf($userlist->get_context());

                if ($person !== null && in_array($person, array_map('intval', $userlist->get_userids()), true)) {
                    $places->erase($person);
                }
            },
        );
    }

    /**
     * Call the repository, each provider in its order and the places of
     * personal data. One that fails does not stop the others.
     *
     * @param class-string<Kernel>                                                $kernelClass
     * @param callable(PrivacyProviderInterface|PrivacyRepositoryInterface): void $call
     * @param callable(PersonalPlaces): void                                      $callPlaces  called when the plugin has a place
     *
     * @throws Throwable the first failure, after every one was asked: Moodle then reports the component as failed
     */
    private static function run(string $kernelClass, string $operation, callable $call, callable $callPlaces): void
    {
        $failure = self::attempt($kernelClass, $operation, PrivacyRepositoryInterface::class, static function () use ($kernelClass, $call): void {
            $call($kernelClass::get(PrivacyRepositoryInterface::class));
        });

        $providers = new PrivacyProviders(new ServiceLocator([]));
        $failed = self::attempt($kernelClass, $operation, self::PROVIDERS_ID, static function () use ($kernelClass, &$providers): void {
            $found = $kernelClass::get(self::PROVIDERS_ID);

            if (!$found instanceof PrivacyProviders) {
                throw new LogicException(sprintf('The service "%s" of %s is not a %s.', self::PROVIDERS_ID, $kernelClass, PrivacyProviders::class));
            }

            $providers = $found;
        });
        $failure ??= $failed;

        foreach ($providers->ids() as $id) {
            $failed = self::attempt($kernelClass, $operation, $id, static function () use ($providers, $id, $call): void {
                $provider = $providers->get($id);

                if (!$provider instanceof PrivacyProviderInterface) {
                    throw new LogicException(sprintf('The service "%s" is tagged "%s" but is not a %s.', $id, self::PROVIDER_TAG, PrivacyProviderInterface::class));
                }

                $call($provider);
            });
            $failure ??= $failed;
        }

        $failed = self::attempt($kernelClass, $operation, PersonalData::class, static function () use ($kernelClass, $callPlaces): void {
            $places = new PersonalPlaces($kernelClass::get(PersonalData::class));

            if ($places->any()) {
                $callPlaces($places);
            }
        });
        $failure ??= $failed;

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }

    /**
     * @param class-string<Kernel> $kernelClass
     * @param callable(): void     $step
     *
     * @return null|Throwable what the step threw, already in the log
     *
     * @throws KernelBootException the kernel logged the failed boot once, and with no kernel nothing else can run
     */
    private static function attempt(string $kernelClass, string $operation, string $provider, callable $step): ?Throwable
    {
        try {
            $step();

            return null;
        } catch (KernelBootException $bootFailure) {
            throw $bootFailure;
        } catch (PlaceFailedException $placeFailure) {
            // The framework logged it.
            return $placeFailure;
        } catch (Throwable $throwable) {
            // The record carries no user id, no context id and no exported value.
            try {
                // The log writes only the message: what failed goes in it.
                $kernelClass::errorLogger()->error(sprintf('Privacy operation "%s" failed in the provider "%s".', $operation, $provider), [
                    'operation' => $operation,
                    'provider' => $provider,
                    'exception' => $throwable,
                ]);
            } catch (Throwable) {
                // A logger that fails never replaces the failure being reported.
            }

            return $throwable;
        }
    }
}
