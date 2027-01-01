<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$guard = 'src/Http/Client/MoodleDestinationGuard.php';
// Moodle is asked, as it wants to be before it says the address, and nobody hears the answer.
$moodle = [$guard, 'if ($this->securityHelper->url_is_blocked($url)) {', 'if ($this->securityHelper->url_is_blocked($url) && false) {'];
$each = [$guard, 'if (!DefaultDestinationGuard::isPublic($ip) || $this->securityHelper->url_is_blocked($literal)) {', 'if (false) {'];

return [
    'the address of a name is not looked at' => [
        'by' => ['h10', 'h11', 'h13'],
        $moodle,
        $each,
        [$guard, 'if (!DefaultDestinationGuard::isPublic($ip)) {', 'if (false) {'],
    ],
    'only the first address of a name is looked at' => [
        'by' => ['h11'],
        $moodle,
        $each,
    ],
    'the client goes to any address' => [
        'by' => ['h10', 'h14'],
        ['src/Runtime/MoodleBootstrap.php', 'return (new GuardedHttpClient(HttpClient::create($options), $guard))->withOptions($proxyOptions);', "return (new GuardedHttpClient(HttpClient::create(\$options), new class implements \\Middag\\Framework\\Http\\Client\\DestinationGuardInterface { public function pin(string \$host, string \$url): string { return '8.8.8.8'; } public function assertConnected(string \$ip, string \$url): void {} }))->withOptions(\$proxyOptions);"],
    ],
];
