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

use FilesystemIterator;
use LogicException;
use Middag\Framework\Http\DependencyInjection\AccessConfigurationPass;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Tests\Cases\Injection\Parts;
use Middag\Framework\Tests\Cases\TemporaryProject;
use Middag\Moodle\Tests\Cases\Host\Browser;
use Middag\Moodle\Tests\Cases\Host\Composition;
use Middag\Moodle\Tests\Cases\Host\FrameworkCases;
use Middag\Moodle\Tests\Cases\Host\PluginApplication;
use Middag\Moodle\Tests\Cases\Host\SiteProcess;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Starts the plugin in this process, to read its errors, and in the pages of
 * the site, to read what a person and the administrator see. What the plugin
 * compiled stays on the disk, as in production.
 */
final class StartAdapter
{
    /** @var array<string, array{project: TemporaryProject, application: null|PluginApplication}> */
    private array $started = [];

    /** @var list<TemporaryProject> */
    private array $projects = [];

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function start(array $step): array
    {
        global $CFG;

        $this->projects[] = $project = TemporaryProject::from(FrameworkCases::folder() . '/Start/App');
        $parts = new Parts($project->directory);
        $this->write($step, $project, $parts);
        $this->started[$step['app'] ?? ''] = ['project' => $project, 'application' => null];
        // A setting that is wrong: what fails goes to a queue that nobody declared.
        $options = ['prepared' => true, 'broken' => !($step['settings_ok'] ?? true)] + (isset($step['version']) ? ['version' => $step['version']] : []);
        putenv('CASE_API_KEY=' . ($step['settings']['api_key'] ?? ''));
        // Where a site says the environment, for this process and for its pages. Who reads the word is the library.
        putenv('MIDDAG_ENV' . (isset($step['environment']) ? "={$step['environment']}" : ''));
        // A plugin says it in its own composition: no setting of Moodle does.
        Composition::$adjust = ($step['access'] ?? 'closed') === 'open' ? static fn (ContainerBuilder $builder) => $builder->setParameter(AccessConfigurationPass::DEFAULT_PARAMETER, AccessDefault::Public->name) : null;
        SiteProcess::application($project->directory, $options);
        SiteProcess::settings((isset($step['environment']) ? ['environment' => $step['environment']] : []) + (($step['debug'] ?? false) ? ['debugdisplay' => 1] : []));

        if (isset($step['prepared'])) {
            // What another start left on the disk of this same application.
            new PluginApplication($project->directory, ['version' => $step['prepared']] + $options);
        }

        $before = count($this->filesOf($project));
        $log = "{$project->directory}/php.log";
        $saved = ini_set('error_log', $log);

        try {
            $application = new PluginApplication($project->directory, $options);
        } catch (Throwable $throwable) {
            return ['started' => false, 'errors' => $this->errors($throwable, $parts)];
        } finally {
            ini_set('error_log', (string) $saved);
        }

        $this->started[$step['app'] ?? '']['application'] = $application;

        return [
            'started' => true,
            'errors' => [],
            'rebuilt' => count($this->filesOf($project)) > $before,
            'left_out' => $this->leftOut($step, $application, $parts, (string) @file_get_contents($log)),
        ] + $this->seen();
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function request(array $step): array
    {
        $application = $this->started[$step['app'] ?? '']['application'] ?? throw new LogicException('It did not start.');
        $request = Request::create('/', parameters: isset($step['person']) ? ['person' => $step['person']] : [], server: ['HTTP_ACCEPT' => 'application/json']);
        $response = $application->handle($request);
        $application->terminate($request, $response);

        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function prepared(array $step): array
    {
        $files = $this->filesOf($this->started['']['project']);
        $found = array_filter($files, static fn (string $file): bool => str_contains((string) file_get_contents($file), $step['look_for']));

        return ['has_secret' => $files === [] ? null : $found !== []];
    }

    public function remove(): void
    {
        putenv('CASE_API_KEY');
        putenv('MIDDAG_ENV');

        foreach ($this->projects as $project) {
            $project->remove();
        }
    }

    /**
     * What a visitor sees, in the pages of the site.
     *
     * @return array{details: bool, access: string}
     */
    private function seen(): array
    {
        $browser = new Browser();
        $fails = $browser->send('GET', '/local/cases/index.php/fails', ['Accept' => 'application/json']);
        $noMark = $browser->send('GET', '/local/cases/index.php/no-mark', ['Accept' => 'application/json']);

        if ($fails['status'] !== 500) {
            throw new LogicException("The page that fails answered {$fails['status']}: {$fails['body']}");
        }

        return [
            'details' => str_contains($fails['body'], 'the text of the error'),
            'access' => match ($noMark['status']) {
                401 => 'closed',
                200 => 'open',
                default => throw new LogicException("The page with no mark answered {$noMark['status']}: {$noMark['body']}"),
            },
        ];
    }

    /**
     * Every part can be fetched from outside, so one that the application does not
     * have was left out. The library says which ones in the log.
     *
     * @param array<string, mixed> $step
     *
     * @return list<string>
     */
    private function leftOut(array $step, PluginApplication $application, Parts $parts, string $log): array
    {
        $told = preg_match('/Left out in production.*?: ([\w\\\, ]+)/', $log, $match) === 1 ? array_map($parts->nameOf(...), explode(', ', trim($match[1]))) : [];
        $missing = array_values(array_filter(array_column($step['parts'], 0), static fn (string $name): bool => !$application->container()->has($parts->classOf($name))));

        if ($told !== $missing) {
            throw new LogicException('The log says that it left out ' . json_encode($told) . ', and the application does not have ' . json_encode($missing) . ".\n{$log}");
        }

        return $missing;
    }

    /** @param array<string, mixed> $step */
    private function write(array $step, TemporaryProject $project, Parts $parts): void
    {
        $develop = $step['only_to_develop'] ?? [];
        $names = array_column($step['parts'], 0);
        $parts->write(array_map(static fn (array $part): array => ['name' => $part[0], 'needs' => $part[1], 'open' => true]
            + (in_array($part[0], $develop, true) ? ['mark' => '#[\\' . When::class . "('dev')]"] : []), $step['parts']));
        $home = in_array('home', $names, true) ? 'Home' : '\stdClass';
        // What one request keeps, in a service with the tag that asks for the reset.
        $parts->file('keeper', "#[\\Symfony\\Component\\DependencyInjection\\Attribute\\AutoconfigureTag('kernel.reset', ['method' => 'reset'])]\nfinal class Keeper implements \\Symfony\\Contracts\\Service\\ResetInterface\n{\n    public ?string \$person = null;\n\n    public function reset(): void\n    {\n        \$this->person = null;\n    }\n}");
        $parts->file('page', <<<PHP
            use Middag\\Framework\\Http\\Attribute\\Auth;
            use Symfony\\Component\\DependencyInjection\\Attribute\\Autowire;
            use Symfony\\Component\\HttpFoundation\\JsonResponse;
            use Symfony\\Component\\HttpFoundation\\Request;
            use Symfony\\Component\\Routing\\Attribute\\Route;

            final class Page
            {
                public function __construct(private Keeper \$keeper, #[Autowire('%case.title%')] private string \$title, #[Autowire('%env(default::CASE_API_KEY)%')] private ?string \$key, private ?{$home} \$home = null) {}

                #[Route('/', methods: ['GET'])]
                #[Auth(login: false)]
                public function show(Request \$request): JsonResponse
                {
                    if (\$request->query->has('person')) {
                        \$this->keeper->person = \$request->query->getString('person');
                    }

                    return new JsonResponse(['sees' => \$this->keeper->person, 'title' => \$this->title, 'built' => \$this->home === null ? 0 : \$this->home::\$count]);
                }

                #[Route('/no-mark', methods: ['GET'])]
                public function noMark(): JsonResponse
                {
                    return new JsonResponse([]);
                }

                #[Route('/fails', methods: ['GET'])]
                #[Auth(login: false)]
                public function fails(): JsonResponse
                {
                    throw new \\RuntimeException('the text of the error');
                }
            }
            PHP);
        mkdir("{$project->directory}/config");
        file_put_contents("{$project->directory}/config/services.php", "<?php\n\nreturn static function (\\Symfony\\Component\\DependencyInjection\\Loader\\Configurator\\ContainerConfigurator \$container): void {\n    \$container->parameters()->set('case.title', " . var_export($step['title'] ?? '', true) . ");\n};\n");
    }

    /** @return list<string> */
    private function filesOf(TemporaryProject $project): array
    {
        $folder = $project->directory . '/middag';

        return is_dir($folder) ? array_values(array_map(
            static fn (SplFileInfo $file): string => $file->getPathname(),
            array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)), false), static fn (SplFileInfo $file): bool => $file->isFile()),
        )) : [];
    }

    /** @return list<string> */
    private function errors(Throwable $throwable, Parts $parts): array
    {
        $lines = preg_split('/\n- /', $throwable->getMessage()) ?: [];

        if (count($lines) > 1) {
            array_shift($lines);
        }

        return array_map(static fn (string $line): string => match (1) {
            preg_match('/service "([^"]+)": argument "\$\w+" of method "[^"]+" references (?:interface|class) "([^"]+)" but no such service exists\./', $line, $match) => $parts->nameOf($match[1]) . ' needs ' . $parts->nameOf($match[2]),
            preg_match('/^Circular reference detected .* path: "([^"]+)"/', $line, $match) => 'circle ' . implode(' > ', array_map($parts->nameOf(...), explode(' -> ', $match[1]))),
            preg_match('/^Nobody said the environment|^The "environment" option "[^"]+" is not dev, test, prod/', $line) => 'environment unknown',
            preg_match('/production does not start with the details of an error on/', $line) => 'debug in production',
            preg_match('/^The access default is Public but an .+ is bound/', $line) => 'access is closed by the code',
            preg_match('/^Invalid Messenger configuration: the failure transport "nowhere" is not a valid transport/', $line) => 'settings wrong',
            default => $line,
        }, $lines);
    }
}
