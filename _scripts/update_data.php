<?php

declare(strict_types=1);

/**
 * Script to update the list of addons of Omeka with the last data.
 *
 * To use, simply run in the terminal, from the root of the sources:
 * ```sh
 * php -f _scripts/update_data.php
 * ```
 *
 * @author Daniel Berthereau
 * @copyright 2017-2024 Daniel Berthereau
 * @license Cecill v2.1
 */

$datapath = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . '_data') . DIRECTORY_SEPARATOR;

// The token is required only to update dates. If empty, the limit will be 60
// requests an hour. With a token, the limit is 5000 requests per hour.
$tokenGithubPath = $datapath . 'token_github.txt';
$tokenGithub = file_exists($tokenGithubPath) ? trim(file_get_contents($tokenGithubPath)) : '';
if (empty($tokenGithub)) {
    echo "Warning: No GitHub token found at {$tokenGithubPath}\n";
    echo "REST API with 60 requests/hour limit. With a token, GraphQL API is used (1 request per addon instead of ~8).\n\n";
} else {
    echo "GitHub token found. Using GraphQL API for optimal performance.\n";
}

$tokenGitlabPath = $datapath . 'token_gitlab.txt';
$tokenGitlab = file_exists($tokenGitlabPath) ? trim(file_get_contents($tokenGitlabPath)) : '';
if (empty($tokenGitlab)) {
    echo "Warning: No GitLab token found at {$tokenGitlabPath}\n";
    echo "GitLab API rate limit will be restricted. Create the file with a personal access token for higher limits.\n\n";
} else {
    echo "GitLab token found. Using GraphQL API for optimal performance.\n";
}

echo "\n";

$options = [
    'token' => [
        'api.github.com' => $tokenGithub,
        'gitlab.com' => $tokenGitlab,
    ],
    // Set options to order addons: order by alphabtic name, then the one that
    // is not a fork first, then the oldest created one, then the alphabetic
    // url.
    // This order avoids the issue with CSV Import, where the upstream master is
    // not updated since a while (tags and release are set on dev branch), and
    // where there are some forks that are not marked as fork, but more recent
    // than the upstream master branch.
    'order' => [
        'Name' => 'asc',
        // Fork is an exception: presence or not, without checking content.
        'Fork source' => 'desc',
        'Creation date' => 'asc',
        // The update may not be the last commit. The same for version.
        // 'Last update' => 'desc',
        'Url' => 'asc',
    ],
    // Filter duplicate addons. A duplicate has the same name and date or version.
    'filterDuplicates' => true,
    // Filter forks only with name, so may remove extensions that are not
    // identified as fork by github.
    'filterFalseForks' => true,
    // Keep forks that are new versions of the source,
    'keepUpdatedForks' => true,
    // Filter false addons (students testing, etc.). See file excluded_urls.txt.
    'filterFalseAddons' => true,
    'excludedUrlsPath' => $datapath . 'excluded_urls.txt',
    // Urls that are never removed as duplicates, for example a repository
    // with the same version than the original one, but used for development.
    'keptUrlsPath' => $datapath . 'kept_urls.txt',
    // Cache invalid urls per type to avoid re-checking them.
    // Each type has its own cache file (e.g., invalid_urls_module.txt).
    'cacheInvalidUrls' => true,
    'cacheInvalidUrlsPath' => $datapath . 'cache/',
    // Cache mirror urls per type to avoid re-checking them.
    // Format: url\tmirror_url_or_none\tdate.
    'cacheMirrorUrls' => true,
    // Update only one or more types of addon ("plugin", "module", "theme", "template").
    'processOnlyType' => [
    ],
    // Update only one or more addons (set the addon url).
    // 'processOnlyAddon' => array('https://github.com/Daniel-KM/Omeka-plugin-UpgradeToOmekaS'),
    'processOnlyAddon' => [
    ],
    // Update data only for new urls (urls without name).
    'processOnlyNewUrls' => false,
    // Process search for topics on github.
    'processSearch' => true,
    // Process update of existing addons and new ones (if search is enabled).
    'processUpdate' => true,
    // Regenerate csv directly, so reformat the csv without useless enclosures.
    // It will skip the search and update processes.
    // This is useful when the csv is edited in a spreadsheet to avoid to change
    // unedited rows.
    'processFormatCsvOnly' => false,
    // Allow to log (in terminal) the process of all the addons, else only
    // updated one will be displayed, and errors.
    'logAllAddons' => true,
    // To debug and to add some logs.
    'debug' => false,
    // To debug only the specified number of addons.
    'debugMax' => 0,
    // To display diff between old and new data. May be "none", "diff", "whole".
    'debugDiff' => 'diff',
    // If true, the updated whole csv is saved in the destination after debug.
    'debugOutput' => false,
    // Run only the JSON build step from existing CSVs (no search, no update, no
    // versions tsv). Useful to (re)build the four omeka_*.json files.
    'processOnlyJson' => false,
];

if (PHP_SAPI === 'cli' && !empty($argv)) {
    $aliases = [
        'json-only' => 'processOnlyJson',
        'only-json' => 'processOnlyJson',
        'only-type' => 'processOnlyType',
        'only-addon' => 'processOnlyAddon',
        'only-new-urls' => 'processOnlyNewUrls',
        'no-search' => ['processSearch', false],
        'no-update' => ['processUpdate', false],
        'format-csv-only' => 'processFormatCsvOnly',
    ];
    $resolveKey = function (string $name) use (&$options, $aliases): ?array {
        if (isset($aliases[$name])) {
            $a = $aliases[$name];
            return is_array($a) ? $a : [$a, null];
        }
        $camel = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $name))));
        if (array_key_exists($camel, $options)) {
            return [$camel, null];
        }
        if (array_key_exists($name, $options)) {
            return [$name, null];
        }
        return null;
    };
    $cast = function ($current, string $value) {
        if (is_bool($current)) {
            return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
        }
        if (is_int($current)) {
            return (int) $value;
        }
        if (is_array($current)) {
            return $value === '' ? [] : array_map('trim', explode(',', $value));
        }
        return $value;
    };
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '-h' || $arg === '--help') {
            echo "Usage: php update_data.php [--option[=value]] ...\n";
            echo "Options (defaults shown): \n";
            foreach ($options as $k => $v) {
                // Never print secrets, only whether they are set.
                if ($k === 'token') {
                    $disp = implode(',', array_map(fn ($t) => $t ? '***' : '', $v));
                } else {
                    $disp = is_bool($v) ? ($v ? 'true' : 'false') : (is_array($v) ? implode(',', $v) : (string) $v);
                }
                echo sprintf("  --%s=%s\n", $k, $disp);
            }
            echo "Aliases: --json-only, --no-search, --no-update, --only-type=, --only-addon=, --format-csv-only\n";
            exit(0);
        }
        if (strncmp($arg, '--', 2) !== 0) {
            continue;
        }
        $body = substr($arg, 2);
        $negate = false;
        if (strncmp($body, 'no-', 3) === 0 && !isset($aliases[$body])) {
            $tryKey = $resolveKey(substr($body, 3));
            if ($tryKey && is_bool($options[$tryKey[0]])) {
                $options[$tryKey[0]] = false;
                continue;
            }
        }
        $eq = strpos($body, '=');
        $name = $eq === false ? $body : substr($body, 0, $eq);
        $value = $eq === false ? null : substr($body, $eq + 1);
        $resolved = $resolveKey($name);
        if ($resolved === null) {
            fwrite(STDERR, "Unknown option: --{$name}\n");
            exit(2);
        }
        [$key, $forced] = $resolved;
        if ($forced !== null) {
            $options[$key] = $forced;
        } elseif ($value === null) {
            $options[$key] = is_bool($options[$key]) ? true : $options[$key];
        } else {
            $options[$key] = $cast($options[$key], $value);
        }
    }
}
if ($options['processOnlyJson']) {
    $options['processSearch'] = false;
    $options['processUpdate'] = false;
}

$types = [
    'plugin' => [
        'source' => $datapath . 'omeka_plugins.csv',
        'destination' => $datapath . 'omeka_plugins.csv',
        'topic' => 'omeka-plugin',
        'keywords' => 'Omeka+plugin',
        'ini' => 'plugin.ini',
    ],
    'module' => [
        'source' => $datapath . 'omeka_s_modules.csv',
        'destination' => $datapath . 'omeka_s_modules.csv',
        'topic' => 'omeka-s-module',
        'keywords' => '"Omeka%20S"+module',
        // Additional search patterns to find more modules.
        'keywords_extra' => [
            'omeka-s-module',
            'omeka-s+module',
            'omekas+module',
        ],
        'ini' => 'config' . DIRECTORY_SEPARATOR . 'module.ini',
        // Known organizations that publish Omeka S modules.
        'organizations' => [
            'github.com' => [
                'Daniel-KM',
                'biblibre',
                'omeka-s-modules',
                'GhentCDH',
                'digihum',
                'chnm',
                'zerocrates',
                'samszo',
                'omeka-j',
                'ateeducacion',
                'ManOnDaMoon',
                'indic-archive',
                'Libnamic',
                'caprowsky',
                'pols12',
                'utarchives',
                'neshmi',
                'Fisk-University',
                'agile-humanities',
            ],
            'gitlab.com' => [
                'Daniel-KM',
                '6piTech',
            ],
        ],
    ],
    'theme' => [
        'source' => $datapath . 'omeka_themes.csv',
        'destination' => $datapath . 'omeka_themes.csv',
        'topic' => 'omeka-theme',
        'keywords' => 'Omeka+theme',
        'ini' => 'theme.ini',
    ],
    'template' => [
        'source' => $datapath . 'omeka_s_themes.csv',
        'destination' => $datapath . 'omeka_s_themes.csv',
        'topic' => 'omeka-s-theme',
        'keywords' => '"Omeka%20S"+theme',
        'keywords_extra' => [
            'omeka-s-theme',
            'omeka-s+theme',
            'omekas+theme',
        ],
        'ini' => 'config' . DIRECTORY_SEPARATOR . 'theme.ini',
        'organizations' => [
            'github.com' => [
                'Daniel-KM',
                'omeka-s-themes',
                'omeka',
                'GhentCDH',
                'biblibre',
                'agile-humanities',
                'ManOnDaMoon',
            ],
            'gitlab.com' => [
                'Daniel-KM',
            ],
        ],
    ],
];

// Pre-load all URLs from all CSV files to avoid cross-type checks during search.
$allUrlsByType = [];
foreach ($types as $type => $args) {
    $allUrlsByType[$type] = [];
    if (file_exists($args['source'])) {
        $rows = UpdateDataExtensions::readCsvRows($args['source']);
        if (!empty($rows)) {
            $csvHeaders = array_flip($rows[0]);
            if (isset($csvHeaders['Url'])) {
                foreach ($rows as $key => $row) {
                    if ($key === 0) {
                        continue;
                    }
                    $url = trim($row[$csvHeaders['Url']] ?? '', '/ ');
                    if ($url) {
                        $allUrlsByType[$type][] = $url;
                    }
                }
            }
        }
    }
}

$scriptStart = microtime(true);
$result = true;

// Display processing plan.
$typesToProcess = $options['processOnlyType']
    ? array_intersect_key($types, array_flip($options['processOnlyType']))
    : $types;
echo "\n";
echo str_repeat('=', 70) . "\n";
echo "Processing plan\n";
echo str_repeat('=', 70) . "\n";
echo sprintf("  %-12s %-35s %s\n", 'Type', 'CSV file', 'Steps');
echo str_repeat('-', 70) . "\n";
$steps = [];
if ($options['processSearch']) $steps[] = 'search';
if ($options['processUpdate']) $steps[] = 'update';
$steps[] = 'filter+order';
$steps[] = 'save';
$steps[] = 'versions';
$stepsStr = implode(' → ', $steps);
foreach ($typesToProcess as $typeName => $typeArgs) {
    echo sprintf(
        "  %-12s %-35s %s\n",
        $typeName,
        basename($typeArgs['source']),
        $stepsStr
    );
}
echo str_repeat('=', 70) . "\n";

foreach ($types as $type => $args) {
    if ($options['processOnlyType'] && !in_array($type, $options['processOnlyType'])) {
        continue;
    }
    // Build the list of URLs from other types to skip during search.
    $otherTypesUrls = [];
    foreach ($allUrlsByType as $otherType => $urls) {
        if ($otherType !== $type) {
            $otherTypesUrls = array_merge($otherTypesUrls, $urls);
        }
    }
    $options['otherTypesUrls'] = array_flip($otherTypesUrls);
    $update = new UpdateDataExtensions($type, $args, $options);
    if ($options['processOnlyJson']) {
        $result = $update->processUpdateJson();
        continue;
    }
    $result = $update->process();
    $update->processUpdateLastVersions();
    $update->processUpdateJson();
}

$totalSeconds = (int) (microtime(true) - $scriptStart);
$hours = (int) ($totalSeconds / 3600);
$minutes = (int) (($totalSeconds % 3600) / 60);
$seconds = $totalSeconds % 60;
$formatted = $hours > 0
    ? sprintf('%dh %02dm %02ds', $hours, $minutes, $seconds)
    : ($minutes > 0
        ? sprintf('%dm %02ds', $minutes, $seconds)
        : sprintf('%ds', $seconds));
echo "\n" . str_repeat('=', 70) . "\n";
echo "Total script duration: {$formatted}\n";
echo str_repeat('=', 70) . "\n";

exit($result ? 0 : 'An error occurred.');

class UpdateDataExtensions
{
    /**
     * Repositories per GraphQL request: 50 is twice faster than 10; 100 fails.
     */
    const GRAPHQL_BATCH_SIZE = 50;

    /**
     * Min own commits of a fork without newer version to be listed.
     */
    const MIN_FORK_COMMITS = 5;

    /**
     * Max pause in seconds requested by a server on rate limit (http 429).
     */
    const MAX_RETRY_AFTER = 300;

    const STAT_FIELDS = [
        'Stars', 'Forks', 'Watchers', 'Open issues', 'Total issues',
        'Open PRs', 'Total PRs', 'Count versions', 'Count tags', 'Total downloads',
    ];

    protected $type = '';
    protected $args = [];
    protected $options = [];

    /**
     * Map of the keys of the plugin ini and the headers of the csv file.
     */
    protected $mappingToUpdate = [
        'common' => [
            'name' => 'Name',
            'author' => 'Author',
            'description' => 'Description',
            'license' => 'License',
            'link' => 'Link',
            'support_link' => 'Support link',
            'version' => 'Last version',
            'tags' => 'Tags',
        ],
        // Omeka 1 / 2 / Classic.
        'plugin' => [
            'required_plugins' => 'Required plugins',
            'optional_plugins' => 'Optional plugins',
            'omeka_minimum_version' => 'Omeka min',
            // Omeka 1.
            'omeka_tested_up_to' => 'Omeka target',
            // Omeka 2.
            'omeka_target_version=' => 'Omeka target',
        ],
        'theme' => [
            'title' => 'Name',
            'omeka_minimum_version' => 'Omeka min',
            'omeka_tested_up_to' => 'Omeka target',
            'omeka_target_version=' => 'Omeka target',
        ],
        // Omeka 3 / S.
        'module' => [
            'omeka_version_constraint' => 'Omeka constraint',
            'module_link' => 'Link',
            'author_link' => 'Author link',
            'dependencies' => 'Dependencies',
        ],
        'template' => [
            'theme_link' => 'Link',
            'author_link' => 'Author link',
        ],
    ];

    protected $headers;
    protected $omekaAddons;

    /**
     * @var int Last HTTP code of a raw file fetch.
     */
    protected $lastRawHttpCode = 0;

    /**
     * @var int[] Timestamp until which a host is rate limited, by host.
     */
    protected $rateLimitedUntil = [];
    protected $updatedAddons;

    /**
     * Progress tracking properties.
     */
    protected $startTime;
    protected $stepStartTime;
    protected $currentStep = '';
    protected $progressCurrent = 0;
    protected $progressTotal = 0;
    protected $lastProgressOutput = 0;

    /**
     * Cache of invalid URLs (URLs without valid ini file for this type).
     * Each entry is url => ['first' => 'YYYY-MM-DD', 'last' => 'YYYY-MM-DD'].
     * @var array
     */
    protected $invalidUrlsCache = [];

    /**
     * First dates of expired entries, so re-adding preserves the original date.
     * @var array
     */
    protected $expiredFirstDates = [];

    /**
     * New invalid URLs found during this run (to be saved at the end).
     * @var array
     */
    protected $newInvalidUrls = [];

    /**
     * Cache of mirror url lookups.
     * Each entry is url => mirror_url (or '' if no mirror found).
     * @var array
     */
    protected $mirrorUrlsCache = [];

    /**
     * New mirror url lookups found during this run (to be saved at the end).
     * @var array
     */
    protected $newMirrorUrls = [];

    /**
     * Cache of GraphQL responses keyed by addon URL.
     * @var array
     */
    protected $graphqlCache = [];

    public function __construct($type, $args = [], $options = [])
    {
        $this->type = $type;
        if (empty($args['destination'])) {
            $args['destination'] = $args['source'];
        }
        $this->args = $args;
        $this->options = $options;

        // Load cached invalid urls for this type.
        $this->loadInvalidUrlsCache();

        // Load cached mirror urls for this type.
        $this->loadMirrorUrlsCache();
    }

    /**
     * Do the full process.
     *
     * @return bool
     */
    public function process()
    {
        // May avoid an issue with Apple Mac (deprecated in PHP 8.1).
        if (PHP_VERSION_ID < 80100) {
            ini_set('auto_detect_line_endings', true);
        }

        $this->log('');
        $this->log(str_repeat('=', 70));
        $this->log(sprintf('Processing: %s', basename($this->args['source'])));
        $this->log(str_repeat('=', 70));

        if ($this->options['debug']) {
            $this->log('Debug mode enabled.');
        }

        if (!$this->checkFiles($this->args['source'], $this->args['destination'])) {
            return false;
        }

        $addons = self::readCsvRows($this->args['source']);
        if (empty($addons)) {
            $this->log(sprintf('No content in the csv file "%s".', $this->args['source']));
            return false;
        }

        if ($this->options['processFormatCsvOnly']) {
            $addons = $this->order($addons);
            $result = $this->saveToCsvFile($this->args['destination'], $addons);
            if (!$result) {
                $this->log(sprintf('An error occurred during saving the csv into the file "%s".', $this->args['destination']));
                return false;
            }
            return true;
        }

        // Get headers by name.
        $headers = array_flip($addons[0]);
        $this->headers = $headers;

        if ($this->options['debug']) {
            $this->log($headers);
        }

        if (!isset($headers['Name'])) {
            $this->log(sprintf('No header "%s".', 'Name'));
            return false;
        }

        if (!isset($headers['Url'])) {
            $this->log(sprintf('No header "%s".', 'Url'));
            return false;
        }

        if ($this->options['processSearch']) {
            $addons = $this->search($addons);
        }

        if ($this->options['processUpdate']) {
            $addons = $this->update($addons);
        }
        if (empty($addons)) {
            return false;
        }

        $this->log('');
        if ($this->updatedAddons) {
            $this->log(sprintf('[Result] %d addons updated with new data.', count($this->updatedAddons)));
        } else {
            $this->log('[Result] No addons were updated.');
        }

        $addons = $this->filterFalseAddons($addons);

        $addons = $this->order($addons);

        $addons = $this->filterDuplicates($addons);

        $addons = $this->mergeSyncedRepos($addons);

        // Re-order after deduplicating may fixes order issues.
        $addons = $this->order($addons);

        if ($this->options['debug'] && !$this->options['debugOutput']) {
            $this->log('Required no output with debug.');
        } else {
            $result = $this->saveToCsvFile($this->args['destination'], $addons);
            if (!$result) {
                $this->log(sprintf('An error occurred during saving the csv into the file "%s".', $this->args['destination']));
                return false;
            }
        }

        // Save the cache of invalid urls discovered during this run.
        $this->saveInvalidUrlsCache();

        // Save the cache of mirror url lookups discovered during this run.
        $this->saveMirrorUrlsCache();

        $this->log('[Done] CSV file saved successfully.');
        $this->log(str_repeat('-', 70));

        return true;
    }

    /**
     * Create the TSV file with last versions from the CSV file.
     */
    public function processUpdateLastVersions()
    {
        $this->log(sprintf('[Versions] Generating %s...', basename(str_replace('.csv', '_versions.tsv', $this->args['destination']))));

        $destination = str_replace('.csv', '_versions.tsv', $this->args['destination']);
        if (!$this->checkFiles($this->args['source'], $destination)) {
            return false;
        }

        $addons = self::readCsvRows($this->args['source']);
        if (empty($addons)) {
            $this->log(sprintf('[Versions] Error: No content in "%s".', $this->args['source']));
            return false;
        }

        // Get headers by name.
        $headers = array_flip($addons[0]);
        $this->headers = $headers;
        unset($addons[0]);

        $addonsLastVersions = [];
        $processedCount = 0;
        $totalAddons = count($addons);

        foreach ($addons as $addon) {
            $addonUrl = trim($addon[$headers['Url']], '/ ');
            if (empty($addonUrl)) {
                continue;
            }

            // Use directory name from CSV if available and properly cased,
            // otherwise compute from URL (which has hyphenated words we can parse).
            $dirNameKey = $headers['Directory name'] ?? null;
            $csvDirName = $dirNameKey !== null ? trim($addon[$dirNameKey] ?? '') : '';
            // If CSV has a value with mixed case (like "AgileTools") or
            // non-ASCII characters (like emoji "🖒"), use it.
            // If CSV value is all lowercase (like "agiletools"), derive from URL instead.
            if (!empty($csvDirName) && ($csvDirName !== strtolower($csvDirName) || preg_match('/[^\x00-\x7F]/', $csvDirName))) {
                $cleanName = $csvDirName;
            } else {
                $cleanName = $this->extractNamespaceFromProjectName(basename($addonUrl));
            }

            if (empty($cleanName)) {
                continue;
            }

            $lastVersion = $addon[$headers['Last version'] ?? $headers['Last Version']] ?? '';

            if (empty($addonsLastVersions[$cleanName])) {
                $addonsLastVersions[$cleanName] = $lastVersion;
            } elseif (version_compare($addonsLastVersions[$cleanName], $lastVersion, '<=')) {
                $addonsLastVersions[$cleanName] = $lastVersion;
            }

            // When the directory name differs from the URL-derived name,
            // also store the URL-derived name as an alias (e.g. "🖒" and "Like").
            $urlDerivedName = $this->extractNamespaceFromProjectName(basename($addonUrl));
            if (!empty($urlDerivedName) && $urlDerivedName !== $cleanName) {
                if (empty($addonsLastVersions[$urlDerivedName])) {
                    $addonsLastVersions[$urlDerivedName] = $lastVersion;
                } elseif (version_compare($addonsLastVersions[$urlDerivedName], $lastVersion, '<=')) {
                    $addonsLastVersions[$urlDerivedName] = $lastVersion;
                }
            }
            $processedCount++;
        }

        if ($this->options['debug'] && !$this->options['debugOutput']) {
            $this->log('[Versions] Debug mode: no output.');
        } else {
            $resultTsv = [];
            foreach ($addonsLastVersions as $addon => $version) {
                $resultTsv[] = [$addon, $version];
            }
            $result = $this->saveToTsvFile($destination, $resultTsv);
            if (!$result) {
                $this->log(sprintf('[Versions] Error saving "%s".', $destination));
                return false;
            }
            /*
            $result = $this->saveToJsonFile($destination, $addonsLastVersions);
            if (!$result) {
                $this->log(sprintf('An error occurred during saving the json into the file "%s".', $destination));
                return false;
            }
            */
        }

        $this->log(sprintf('[Versions] Saved %d unique addons to TSV.', count($addonsLastVersions)));

        return true;
    }

    /**
     * Create the JSON file mirroring omeka.org add-ons format.
     *
     * @link https://omeka.org/add-ons/json/s_module.json
     */
    public function processUpdateJson()
    {
        $destination = str_replace('.csv', '.json', $this->args['destination']);
        $this->log(sprintf('[Json] Generating %s...', basename($destination)));

        if (!$this->checkFiles($this->args['source'], $destination)) {
            return false;
        }

        $rows = self::readCsvRows($this->args['source']);
        if (empty($rows)) {
            $this->log(sprintf('[Json] Error: No content in "%s".', $this->args['source']));
            return false;
        }

        $headers = array_flip($rows[0]);
        unset($rows[0]);

        $typeMap = [
            'plugin' => 'classic_plugin',
            'theme' => 'classic_theme',
            'module' => 's_module',
            'template' => 's_theme',
        ];
        $jsonType = $typeMap[$this->type] ?? $this->type;

        $get = function (array $row, string $key) use ($headers): string {
            return isset($headers[$key]) ? trim((string) ($row[$headers[$key]] ?? '')) : '';
        };

        $output = [];
        if (file_exists($destination)) {
            $existing = json_decode((string) file_get_contents($destination), true);
            if (is_array($existing)) {
                $output = $existing;
            }
        }

        // Existing entries by repository, since the key may change.
        $existingByRepo = [];
        foreach ($output as $entry) {
            $existingByRepo[strtolower(($entry['owner'] ?? '') . '/' . ($entry['repo'] ?? ''))] = $entry;
        }

        $keys = [];
        $total = count($rows);
        $processed = 0;
        $fetched = 0;
        $startTime = microtime(true);
        $progressInterval = max(1, min(10, (int) ($total / 20)));
        $this->log(sprintf('[Json] Processing %d addons...', $total));
        foreach ($rows as $row) {
            ++$processed;
            if ($processed % $progressInterval === 0 || $processed === $total) {
                $elapsed = microtime(true) - $startTime;
                $this->log(sprintf(
                    '[Json] %d/%d (%d%%) - %d releases fetched [step: %s elapsed, ~%s remaining]',
                    $processed,
                    $total,
                    round($processed / $total * 100),
                    $fetched,
                    $this->formatTime($elapsed),
                    $this->formatTime($elapsed / $processed * ($total - $processed))
                ));
            }
            $name = $get($row, 'Name');
            if ($name === '') {
                continue;
            }
            $url = rtrim($get($row, 'Url'), '/');
            if ($url === '') {
                continue;
            }
            $dirName = $get($row, 'Directory name');
            if ($dirName === '' || $dirName === strtolower($dirName)) {
                $derived = $this->extractNamespaceFromProjectName(basename($url));
                if ($derived !== '') {
                    $dirName = $derived;
                }
            }
            if ($dirName === '') {
                $dirName = $name;
            }

            $owner = '';
            $repo = '';
            if (preg_match('~^https?://(?:www\.)?(?:github|gitlab)\.com/([^/]+)/([^/]+)~i', $url, $m)) {
                $owner = $m[1];
                $repo = $m[2];
            }

            $version = $get($row, 'Last version');
            $constraint = $get($row, 'Omeka constraint');
            $downloadUrl = $get($row, 'Last released zip');
            $registered = $get($row, 'Creation date');

            $key = $name;
            if (isset($keys[$key]) && ($output[$key]['owner'] ?? '') !== '' && $owner !== '' && $output[$key]['owner'] !== $owner) {
                $key = $name . '_' . $owner;
            }

            $existingEntry = $owner !== ''
                ? ($existingByRepo[strtolower($owner . '/' . $repo)] ?? null)
                : ($output[$key] ?? null);
            $versions = is_array($existingEntry['versions'] ?? null) ? $existingEntry['versions'] : [];

            $addonId = (int) ($existingEntry['id'] ?? 0);
            if ($addonId === 0) {
                $addonId = (int) sprintf('%u', crc32($jsonType . '|' . $owner . '/' . $repo . '|' . $dirName));
            }

            $buildVersion = function (array $rel) use ($addonId): array {
                $tag = $rel['tag_name'] ?? $rel['version'] ?? '';
                $ver = $rel['version'] ?? ltrim($tag, 'vV');
                $dl = $rel['download_url'] ?? '';
                $assetName = $dl !== '' ? basename(parse_url($dl, PHP_URL_PATH) ?: $dl) : '';
                $vid = (int) sprintf('%u', crc32($addonId . '|' . $ver));
                $aid = $assetName !== '' ? (int) sprintf('%u', crc32($dl)) : 0;
                $created = $rel['created'] ?? '';
                return [
                    'addon_id' => $addonId,
                    'asset_id' => $aid,
                    'asset_name' => $assetName,
                    'created' => $created,
                    'download_url' => $dl,
                    'downloads' => (int) ($rel['downloads'] ?? 0),
                    'id' => $vid,
                    'omeka_version_constraint' => $rel['omeka_version_constraint'] ?? '',
                    'tag_name' => $tag,
                    'version' => $ver,
                ];
            };

            // TODO Releases ne sont pas publiées sur GitLab : utiliser le
            // miroir GitHub quand disponible. Quand GitLab supportera la
            // publication des releases côté API, retirer ce contournement.
            $fetchUrl = $url;
            if (stripos(parse_url($url, PHP_URL_HOST) ?? '', 'gitlab.com') !== false) {
                $alternates = array_filter(array_map('trim', explode(',', $get($row, 'Alternate urls'))));
                foreach ($alternates as $alt) {
                    if (stripos(parse_url($alt, PHP_URL_HOST) ?? '', 'github.com') !== false) {
                        $fetchUrl = $alt;
                        break;
                    }
                }
            }

            $isIncomplete = function (array $v): bool {
                return empty($v['omeka_version_constraint'])
                    || !self::isUrlForVersion((string) ($v['download_url'] ?? ''), (string) ($v['version'] ?? ''));
            };
            $hasIncomplete = false;
            foreach ($versions as $v) {
                if ($isIncomplete($v)) {
                    $hasIncomplete = true;
                    break;
                }
            }

            // Re-fetch only when the repository changed since the last check:
            // incomplete versions are often definitive (no release asset, no
            // constraint for Omeka Classic) and the count of versions sums the
            // releases of synced mirrors, so it may never be reached.
            $lastUpdate = $get($row, 'Last update');
            $releasesChecked = (string) ($existingEntry['releases_checked'] ?? '');
            $countVersions = (int) $get($row, 'Count versions');
            $isChanged = $lastUpdate === '' || $releasesChecked !== $lastUpdate;
            $isFetched = $isChanged && (count($versions) < $countVersions || $hasIncomplete);
            if ($isFetched) {
                ++$fetched;
                $releasesChecked = $lastUpdate;
                foreach ($this->fetchAllReleases($fetchUrl) as $rel) {
                    $v = $rel['version'];
                    if ($v === '') {
                        continue;
                    }
                    if (isset($versions[$v]) && !$isIncomplete($versions[$v])) {
                        continue;
                    }
                    $versions[$v] = $buildVersion($rel);
                }
            }

            if ($version !== '') {
                $existingV = $versions[$version] ?? [];
                $existingUrl = $existingV['download_url'] ?? '';
                // Without zip for the version, use the last released zip when it
                // has the same constraint, else the archive of the default
                // branch, required by old installers.
                $versionUrl = self::isUrlForVersion($existingUrl, $version)
                    ? $existingUrl
                    : (self::isUrlForVersion($downloadUrl, $version) ? $downloadUrl : '');
                if ($versionUrl === '' && $downloadUrl !== '') {
                    foreach ($versions as $k => $v) {
                        if ((string) $k !== $version
                            && ($v['download_url'] ?? '') === $downloadUrl
                            && ($v['omeka_version_constraint'] ?? '') === $constraint
                        ) {
                            $versionUrl = $downloadUrl;
                            break;
                        }
                    }
                }
                $merged = $buildVersion([
                    'tag_name' => $existingV['tag_name'] ?? $version,
                    'version' => $version,
                    'download_url' => $versionUrl ?: self::defaultBranchArchiveUrl($url, $repo),
                    'created' => $existingV['created'] ?? '',
                    'downloads' => $existingV['downloads'] ?? 0,
                    'omeka_version_constraint' => $constraint,
                ]);
                $versions[$version] = $merged + $existingV;
            }

            uksort($versions, 'version_compare');

            $keys[$key] = true;
            $output[$key] = [
                'dirname' => $dirName,
                'id' => $addonId,
                'latest_version' => $version !== '' ? $version : ($existingEntry['latest_version'] ?? ''),
                'owner' => $owner !== '' ? $owner : ($existingEntry['owner'] ?? ''),
                'registered' => $registered !== '' ? $registered : ($existingEntry['registered'] ?? ''),
                'releases_checked' => $releasesChecked,
                'repo' => $repo !== '' ? $repo : ($existingEntry['repo'] ?? ''),
                'type' => $jsonType,
                'versions' => $versions,
            ];

            // Save after each fetch only, to keep remote data on interruption.
            if ($isFetched && !($this->options['debug'] && !$this->options['debugOutput'])) {
                $sorted = $output;
                ksort($sorted);
                $this->saveToJsonFile($destination, $sorted);
            }
        }

        // Remove the addons that are no more in the csv file.
        $output = array_intersect_key($output, $keys);
        ksort($output);

        if ($this->options['debug'] && !$this->options['debugOutput']) {
            $this->log('[Json] Debug mode: no output.');
            return true;
        }

        $result = $this->saveToJsonFile($destination, $output);
        if (!$result) {
            $this->log(sprintf('[Json] Error saving "%s".', $destination));
            return false;
        }

        $this->log(sprintf('[Json] Saved %d addons to JSON.', count($output)));
        return true;
    }

    /**
     * @param array $addons
     * @return array
     */
    protected function search(array $addons)
    {
        $headers = $this->headers;

        // Get the list of urls.
        $urls = array_map(function ($v) use ($headers) {
            return $v[$headers['Url']];
        }, $addons);

        $newUrls = [];

        // Build multiple search queries to catch more modules.
        // The main query uses the standard keywords.
        // "is:public" is required: the requests are authenticated, so without
        // it the search returns the private repositories readable by the token.
        $searches = [
            'keywords' => 'https://api.github.com/search/repositories?q=' . $this->args['keywords'] . '+fork%3Afalse+is%3Apublic' . '+in:topics,name,description,readme',
        ];

        // Add extra keyword searches if configured.
        if (!empty($this->args['keywords_extra'])) {
            foreach ($this->args['keywords_extra'] as $i => $extraKeywords) {
                $searches['extra_' . $i] = 'https://api.github.com/search/repositories?q=' . $extraKeywords . '+fork%3Afalse+is%3Apublic' . '+in:topics,name,description,readme';
            }
        }

        // Add topic-based search.
        if (!empty($this->args['topic'])) {
            $searches['topic'] = 'https://api.github.com/search/repositories?q=topic%3A' . $this->args['topic'] . '+fork%3Afalse+is%3Apublic';
        }

        foreach ($searches as $searchType => $url) {
            // // Limit the search to the last month.
            // $date = (new DateTime('first day of previous month'))->format('Y-m-d');
            // $url .= '++pushed%3A%3E' . $date;
            // Sort by last updated to get the new plugins first.
            $url .= '&s=updated';

            $url .= '&per_page=100';

            if ($this->options['debug']) {
                $this->log(sprintf('curl %s', $url));
                $time = time();
            }
            $response = $this->curl($url);
            if ($this->options['debug']) {
                $this->log(sprintf('    %d seconds', (time() - $time)));
            }
            if ($response) {
                $totalCount = $response->total_count;
                $this->log(sprintf(
                    '[Search:%s] Found %d repositories matching "%s"',
                    $searchType,
                    $totalCount,
                    $this->type
                ));

                if ($totalCount > 0) {
                    $totalProcessed = 0;
                    $page = 1;
                    $totalPages = (int) ceil($totalCount / 100);
                    do {
                        if ($page > 1) {
                            $urlPage = $url . '&page=' . $page;
                            $response = $this->curl($urlPage);
                            // A special check to avoid an infinite loop.
                            if (!$response || $response->total_count === 0 || count($response->items) === 0) {
                                break;
                            }
                        }
                        $resultNewUrls = $this->filterNewUrlsFromSearchResults($response, $urls);
                        $addons = array_merge($addons, $resultNewUrls['new_addons']);
                        $urls = array_merge($urls, $resultNewUrls['new_urls']);
                        $newUrls = array_merge($newUrls, $resultNewUrls['new_urls']);
                        $totalProcessed += count($response->items);

                        $this->log(sprintf(
                            '[Search:%s] Page %d/%d: processed %d/%d repos, found %d new URLs',
                            $searchType,
                            $page,
                            $totalPages,
                            $totalProcessed,
                            $totalCount,
                            count($resultNewUrls['new_urls'])
                        ));

                        ++$page;
                    } while ($totalProcessed < $totalCount);
                }
            } else {
                $this->log(sprintf('[Search:%s] No results from GitHub API.', $searchType));
            }
        }

        // Search known organizations on GitHub.
        $resultOrgs = $this->searchOrganizations($urls);
        $addons = array_merge($addons, $resultOrgs['new_addons']);
        $urls = array_merge($urls, $resultOrgs['new_urls']);
        $newUrls = array_merge($newUrls, $resultOrgs['new_urls']);

        // Search GitLab.
        $resultGitLab = $this->searchGitLab($urls);
        $addons = array_merge($addons, $resultGitLab['new_addons']);
        $urls = array_merge($urls, $resultGitLab['new_urls']);
        $newUrls = array_merge($newUrls, $resultGitLab['new_urls']);

        $this->log('');
        if ($newUrls) {
            $this->log(sprintf('[Search] Found %d new URLs for %s:', count($newUrls), $this->type));
            foreach ($newUrls as $url) {
                $this->log(sprintf('  + %s', $url));
            }
        } else {
            $this->log(sprintf('[Search] No new URLs found for %s.', $this->type));
        }

        return $addons;
    }

    /**
     * Search repositories in known organizations.
     *
     * @param array $urls Existing URLs to filter out.
     * @return array New addons and URLs found.
     */
    protected function searchOrganizations(array $urls)
    {
        $newAddons = [];
        $newUrls = [];

        if (empty($this->args['organizations'])) {
            return ['new_addons' => $newAddons, 'new_urls' => $newUrls];
        }

        $headers = $this->headers;
        $addonBase = array_fill(0, count($headers), null);
        $toExclude = !empty($this->options['filterFalseAddons']) && file_exists($this->options['excludedUrlsPath'])
            ? array_filter(array_map('trim', explode("\n", file_get_contents($this->options['excludedUrlsPath']))))
            : [];

        // Search GitHub organizations.
        if (!empty($this->args['organizations']['github.com'])) {
            $this->log('[Search:orgs] Searching known GitHub organizations...');
            foreach ($this->args['organizations']['github.com'] as $org) {
                // "type=public": the requests are authenticated, so "type=all"
                // would include the private repositories readable by the token.
                $apiUrl = 'https://api.github.com/users/' . $org . '/repos?per_page=100&type=public';
                $page = 1;
                $foundInOrg = 0;

                do {
                    $url = $apiUrl . '&page=' . $page;
                    $response = $this->curl($url, [], false);

                    if (empty($response) || !is_array($response)) {
                        break;
                    }

                    foreach ($response as $repo) {
                        $repoUrl = $repo->html_url;

                        // Defensive: never publish a non-public repository.
                        if (!empty($repo->private) || (isset($repo->visibility) && $repo->visibility !== 'public')) {
                            $this->log(sprintf('[Private skipped] %s', $repoUrl));
                            continue;
                        }

                        // Skip if already known or excluded.
                        if (in_array($repoUrl, $urls) || in_array($repoUrl, $newUrls)) {
                            continue;
                        }
                        if (in_array($repoUrl, $toExclude)) {
                            continue;
                        }
                        if ($repo->fork) {
                            continue;
                        }
                        // Skip URLs already known to belong to another type.
                        if ($this->isUrlInOtherType($repoUrl)) {
                            continue;
                        }

                        // Check if this looks like an Omeka S addon by checking for ini file.
                        $ini = $this->getIniForAddon($repoUrl);
                        if (empty($ini)) {
                            continue;
                        }

                        $addon = $addonBase;
                        $addon[$headers['Url']] = $repoUrl;
                        $newAddons[] = $addon;
                        $newUrls[] = $repoUrl;
                        $foundInOrg++;

                        if ($this->options['debug']) {
                            $this->log(sprintf('[Search:orgs] NEW from %s: %s', $org, $repoUrl));
                        }
                    }

                    // If less than 100 repos, we've reached the end.
                    if (count($response) < 100) {
                        break;
                    }
                    $page++;
                } while ($page <= 10); // Safety limit.

                if ($foundInOrg > 0) {
                    $this->log(sprintf('[Search:orgs] Found %d new repos in %s', $foundInOrg, $org));
                }
            }
        }

        // Search GitLab organizations/groups.
        if (!empty($this->args['organizations']['gitlab.com'])) {
            $this->log('[Search:orgs] Searching known GitLab groups...');
            foreach ($this->args['organizations']['gitlab.com'] as $group) {
                $encodedGroup = self::encodeGitLabPath($group);
                // A namespace is either a group or a user: /groups/ answers 404
                // for a user and /users/ answers 404 for a group, so detect the
                // right endpoint. The probe is cached by curl(), so the first
                // page is not fetched twice.
                $apiUrl = 'https://gitlab.com/api/v4/groups/' . $encodedGroup . '/projects?per_page=100&include_subgroups=true&visibility=public';
                $probe = $this->curl($apiUrl . '&page=1', [], false);
                if (empty($probe) || !is_array($probe)) {
                    $apiUrl = 'https://gitlab.com/api/v4/users/' . $encodedGroup . '/projects?per_page=100&visibility=public';
                }
                $page = 1;
                $foundInOrg = 0;

                do {
                    $url = $apiUrl . '&page=' . $page;
                    $response = $this->curl($url, [], false);

                    if (empty($response) || !is_array($response)) {
                        break;
                    }

                    foreach ($response as $project) {
                        $repoUrl = $project->web_url;

                        // Defensive: never publish a non-public project.
                        if (($project->visibility ?? 'public') !== 'public') {
                            $this->log(sprintf('[Private skipped] %s', $repoUrl));
                            continue;
                        }

                        // Skip if already known or excluded.
                        if (in_array($repoUrl, $urls) || in_array($repoUrl, $newUrls)) {
                            continue;
                        }
                        if (in_array($repoUrl, $toExclude)) {
                            continue;
                        }
                        // Skip URLs already known to belong to another type.
                        if ($this->isUrlInOtherType($repoUrl)) {
                            continue;
                        }

                        // Check if this looks like an Omeka S addon.
                        $ini = $this->getIniForAddon($repoUrl);
                        if (empty($ini)) {
                            continue;
                        }

                        $addon = $addonBase;
                        $addon[$headers['Url']] = $repoUrl;
                        $newAddons[] = $addon;
                        $newUrls[] = $repoUrl;
                        $foundInOrg++;

                        if ($this->options['debug']) {
                            $this->log(sprintf('[Search:orgs] NEW from %s: %s', $group, $repoUrl));
                        }
                    }

                    if (count($response) < 100) {
                        break;
                    }
                    $page++;
                } while ($page <= 10);

                if ($foundInOrg > 0) {
                    $this->log(sprintf('[Search:orgs] Found %d new repos in %s', $foundInOrg, $group));
                }
            }
        }

        $this->log(sprintf('[Search:orgs] Total: %d new URLs from organizations', count($newUrls)));

        return ['new_addons' => $newAddons, 'new_urls' => $newUrls];
    }

    /**
     * Search GitLab for Omeka S modules.
     *
     * @param array $urls Existing URLs to filter out.
     * @return array New addons and URLs found.
     */
    protected function searchGitLab(array $urls)
    {
        $newAddons = [];
        $newUrls = [];

        $headers = $this->headers;
        $addonBase = array_fill(0, count($headers), null);
        $toExclude = !empty($this->options['filterFalseAddons']) && file_exists($this->options['excludedUrlsPath'])
            ? array_filter(array_map('trim', explode("\n", file_get_contents($this->options['excludedUrlsPath']))))
            : [];

        // GitLab search queries adapted to the current type.
        $searchTerms = [];
        if (!empty($this->args['topic'])) {
            $searchTerms[] = $this->args['topic'];
        }
        switch ($this->type) {
            case 'module':
                $searchTerms[] = 'omeka-s-module';
                $searchTerms[] = 'omeka module';
                break;
            case 'template':
                $searchTerms[] = 'omeka-s-theme';
                $searchTerms[] = 'omeka theme';
                break;
            case 'plugin':
                $searchTerms[] = 'omeka-plugin';
                $searchTerms[] = 'omeka plugin';
                break;
            case 'theme':
                $searchTerms[] = 'omeka-theme';
                $searchTerms[] = 'omeka theme classic';
                break;
        }

        $this->log('[Search:gitlab] Searching GitLab...');

        foreach ($searchTerms as $term) {
            $apiUrl = 'https://gitlab.com/api/v4/projects?search=' . urlencode($term) . '&per_page=100&visibility=public';
            $page = 1;

            do {
                $url = $apiUrl . '&page=' . $page;
                $response = $this->curl($url, [], false);

                if (empty($response) || !is_array($response)) {
                    break;
                }

                foreach ($response as $project) {
                    $repoUrl = $project->web_url;

                    // Defensive: never publish a non-public project.
                    if (($project->visibility ?? 'public') !== 'public') {
                        $this->log(sprintf('[Private skipped] %s', $repoUrl));
                        continue;
                    }

                    // Skip if already known or excluded.
                    if (in_array($repoUrl, $urls) || in_array($repoUrl, $newUrls)) {
                        continue;
                    }
                    if (in_array($repoUrl, $toExclude)) {
                        continue;
                    }
                    // Skip URLs already known to belong to another type.
                    if ($this->isUrlInOtherType($repoUrl)) {
                        continue;
                    }

                    // Check if this looks like an Omeka S addon.
                    $ini = $this->getIniForAddon($repoUrl);
                    if (empty($ini)) {
                        continue;
                    }

                    $addon = $addonBase;
                    $addon[$headers['Url']] = $repoUrl;
                    $newAddons[] = $addon;
                    $newUrls[] = $repoUrl;

                    if ($this->options['debug']) {
                        $this->log(sprintf('[Search:gitlab] NEW: %s', $repoUrl));
                    }
                }

                if (count($response) < 100) {
                    break;
                }
                $page++;
            } while ($page <= 5); // Safety limit for GitLab.
        }

        $this->log(sprintf('[Search:gitlab] Total: %d new URLs from GitLab', count($newUrls)));

        return ['new_addons' => $newAddons, 'new_urls' => $newUrls];
    }

    /**
     * Helper to process results of a search.
     *
     * @param object $response
     * @param array $urls The list of existing urls to filter the response.
     * @result array A list of new addons and new urls.
     */
    protected function filterNewUrlsFromSearchResults($response, $urls)
    {
        $headers = $this->headers;
        $addonBase = array_fill(0, count($headers), null);
        $newAddons = [];
        $newUrls = [];
        $toExclude = !empty($this->options['filterFalseAddons']) && file_exists($this->options['excludedUrlsPath'])
          ? array_filter(array_map('trim', explode("\n", file_get_contents($this->options['excludedUrlsPath']))))
          : [];

        foreach ($response->items as $repo) {
            // Defensive: never publish a non-public repository, whatever the
            // scope of the token used for the authenticated requests.
            if (!empty($repo->private) || (isset($repo->visibility) && $repo->visibility !== 'public')) {
                $this->log(sprintf('[Private skipped] %s', $repo->html_url));
                continue;
            }
            if (in_array($repo->html_url, $urls)) {
                if ($this->options['debug']) {
                    $this->log(sprintf('Exists    : %s', $repo->html_url));
                }
                continue;
            }
            if (in_array($repo->html_url, $toExclude)) {
                if ($this->options['debug']) {
                    $this->log(sprintf('Excluded  : %s', $repo->html_url));
                }
                continue;
            }
            if ($repo->fork) {
                if ($this->options['debug']) {
                    $this->log(sprintf('Is fork   : %s', $repo->html_url));
                }
                continue;
            }
            // Skip URLs already known to belong to another type.
            if ($this->isUrlInOtherType($repo->html_url)) {
                if ($this->options['debug']) {
                    $this->log(sprintf('Other type: %s', $repo->html_url));
                }
                continue;
            }
            // Check if there is a config file to avoid false result.
            $ini = $this->getIniForAddon($repo->html_url);
            if (empty($ini)) {
                continue;
            }

            if ($this->options['debug']) {
                $this->log(sprintf('NEW       : %s', $repo->html_url));
            }

            $addon = $addonBase;
            $addon[$headers['Url']] = $repo->html_url;
            $newAddons[] = $addon;
            $urls[] = $repo->html_url;
            $newUrls[] = $repo->html_url;
        }

        return [
            'new_addons' => $newAddons,
            'new_urls' => $newUrls,
        ];
    }

    /**
     * Regenerate data.
     *
     * @param array $addons
     * @return array
     */
    protected function update(array $addons)
    {
        $headers = $this->headers;

        $this->log('[Update] Fetching addon list from omeka.org...');
        $omekaAddons = $this->fetchOmekaAddons();
        $this->omekaAddons = $omekaAddons;
        $this->log(sprintf('[Update] Found %d addons on omeka.org', count($omekaAddons)));

        $this->updatedAddons = [];

        // Count total addons to process (excluding header)
        $totalAddons = count($addons) - 1;
        $processedCount = 0;
        $skippedCount = 0;
        $this->startTime = microtime(true);

        $this->log(sprintf('[Update] Processing %d addons...', $totalAddons));
        $this->log('');

        // Collect all addon URLs to process for batch prefetching
        $addonUrlsToProcess = [];
        foreach ($addons as $key => $addon) {
            if ($key === 0) {
                continue;
            }
            $addonUrl = trim($addon[$headers['Url']] ?? '', '/ ');
            if (empty($addonUrl)) {
                continue;
            }
            if ($this->options['processOnlyAddon'] && !in_array($addonUrl, $this->options['processOnlyAddon'])) {
                continue;
            }
            $addonName = $addon[$headers['Name']] ?? '';
            if ($addonName && $this->options['processOnlyNewUrls']) {
                continue;
            }
            if ($this->options['debug'] && $this->options['debugMax'] && $key > $this->options['debugMax']) {
                continue;
            }
            $addonUrlsToProcess[$key] = $addonUrl;
        }

        // Prefetch API data in batches of 10 for faster processing
        $batchSize = self::GRAPHQL_BATCH_SIZE;
        $urlBatches = array_chunk($addonUrlsToProcess, $batchSize, true);
        $totalBatches = count($urlBatches);
        $this->log(sprintf('[Update] Prefetching data in %d batches of %d...', $totalBatches, $batchSize));

        foreach ($addons as $key => $addon) {
            if ($key === 0) {
                continue;
            }
            $addonUrl = trim($addon[$headers['Url']] ?? '', '/ ');
            if (empty($addonUrl)) {
                $skippedCount++;
                continue;
            }

            if ($this->options['processOnlyAddon'] && !in_array($addonUrl, $this->options['processOnlyAddon'])) {
                $skippedCount++;
                continue;
            }

            $addonName = $addon[$headers['Name']] ?? '';
            if ($addonName && $this->options['processOnlyNewUrls']) {
                $skippedCount++;
                continue;
            }

            // Set a temp addon name.
            if (empty($addonName)) {
                $addonName = basename($addonUrl);
            }

            if ($this->options['debug']) {
                if ($this->options['debugMax'] && $key > $this->options['debugMax']) {
                    break;
                }
            }

            // Prefetch next batch when starting a new batch
            $batchIndex = (int) floor($processedCount / $batchSize);
            if ($processedCount % $batchSize === 0 && isset($urlBatches[$batchIndex])) {
                $this->prefetchAddonData(array_values($urlBatches[$batchIndex]));
            }

            $processedCount++;
            $elapsed = microtime(true) - $this->startTime;
            $eta = $processedCount > 0 ? ($elapsed / $processedCount) * ($totalAddons - $processedCount) : 0;
            $percent = round(($processedCount / $totalAddons) * 100);

            // Show progress every 5% or every 10 items (whichever is more frequent)
            $progressInterval = max(1, min(10, (int)($totalAddons / 20)));
            if ($processedCount % $progressInterval === 0 || $processedCount === $totalAddons) {
                $this->log(sprintf(
                    '[Update] %d/%d (%d%%) - %s [step: %s elapsed, ~%s remaining]',
                    $processedCount,
                    $totalAddons,
                    $percent,
                    $addonName,
                    $this->formatTime($elapsed),
                    $this->formatTime($eta)
                ));
            }

            $addons[$key] = $this->updateAddon($addon);
        }

        $totalElapsed = microtime(true) - $this->startTime;
        $this->log('');
        $this->log(sprintf(
            '[Update] Completed: %d processed, %d skipped [%s total]',
            $processedCount,
            $skippedCount,
            $this->formatTime($totalElapsed)
        ));

        if (!$this->options['processOnlyNewUrls']) {
            foreach ($this->omekaAddons as $omekaAddon) {
                if (empty($omekaAddon['checked'])) {
                    $unref = isset($omekaAddon['title'])
                        ? $omekaAddon['title']
                        : $omekaAddon['name'];
                    $url = '';
                    foreach ($addons as $addon) {
                        if ($addon[$headers['Name']] == $unref) {
                            $url = trim($addon[$headers['Url']], '/ ');
                            if ($addon[$headers['Name']]) {
                                $unref = $addon[$headers['Name']];
                            }
                            break;
                        }
                    }
                    if (empty($url)
                            || (
                                $this->options['processOnlyAddon']
                                && !in_array($url, $this->options['processOnlyAddon'])
                        )) {
                        continue;
                    }
                    $this->log('[Unreferenced  ]' . ' ' . $unref);
                }
            }
        }

        return $addons;
    }

    /**
     * Regenerate data for one row.
     *
     * @param array $addon
     * @return array
     */
    protected function updateAddon(array $addon)
    {
        $headers = $this->headers;
        $omekaAddons = &$this->omekaAddons;
        $currentAddon = $addon;

        // Set the name or a temp addon name.
        $addonUrl = trim($addon[$headers['Url']], '/ ');
        $addonName = $addon[$headers['Name']] ?: basename($addonUrl);

        // Clear the stats, that may include the stats of mirrors, so a stat
        // that cannot be fetched is not summed again with the mirrors.
        foreach (self::STAT_FIELDS as $field) {
            if (isset($headers[$field])) {
                $addon[$headers[$field]] = '';
            }
        }

        // Try GraphQL first (single request for all data), fall back to REST.
        $graphqlData = $this->fetchAddonGraphQL($addonUrl);

        if ($graphqlData !== null) {
            // GraphQL returned all data in a single request.
            $graphqlFields = array(
                'Creation date', 'Last update', 'Last activity',
                'Fork source',
                'Last released zip', 'Directory name',
                'Count versions', 'Count tags', 'Total downloads',
                'Stars', 'Forks', 'Watchers',
                'Open issues', 'Total issues', 'Open PRs', 'Total PRs',
            );
            foreach ($graphqlFields as $field) {
                if (isset($headers[$field]) && isset($graphqlData[$field]) && $graphqlData[$field] !== '') {
                    $addon[$headers[$field]] = $graphqlData[$field];
                }
            }

            // Use ini from GraphQL response, or fall back to REST for ini.
            $ini = $graphqlData['_ini_content'] ?? null;
            if (empty($ini)) {
                $ini = $this->getIniForAddon($addonUrl, $addon[$headers['Ini path']] ?? null);
            }
        } else {
            // Fall back to REST API (multiple requests).
            $value = $this->findData($addonUrl, 'creation date');
            if ($value) {
                $addon[$headers['Creation date']] = $value;
            }

            $value = $this->findData($addonUrl, 'last update');
            if ($value) {
                $addon[$headers['Last update']] = $value;
            }

            $value = $this->findData($addonUrl, 'last activity');
            if ($value) {
                $addon[$headers['Last activity']] = $value;
            }

            $value = $this->findData($addonUrl, 'fork source');
            if ($value) {
                $addon[$headers['Fork source']] = $value;
            }

            $value = $this->findData($addonUrl, 'last released zip');
            if ($value) {
                $addon[$headers['Last released zip']] = $value;
            }

            $value = $this->findData($addonUrl, 'directory name');
            if ($value) {
                $addon[$headers['Directory name']] = $value;
            }

            $value = $this->findData($addonUrl, 'count versions');
            if ($value !== '' && $value !== null) {
                $addon[$headers['Count versions']] = $value;
            }

            $value = $this->findData($addonUrl, 'count tags');
            if ($value !== '') {
                $addon[$headers['Count tags']] = $value;
            }

            $value = $this->findData($addonUrl, 'total downloads');
            if ($value !== '' && $value !== null) {
                $addon[$headers['Total downloads']] = $value;
            }

            $value = $this->findData($addonUrl, 'stars');
            if ($value !== '') {
                $addon[$headers['Stars']] = $value;
            }

            $value = $this->findData($addonUrl, 'forks');
            if ($value !== '') {
                $addon[$headers['Forks']] = $value;
            }

            $value = $this->findData($addonUrl, 'watchers');
            if ($value !== '') {
                $addon[$headers['Watchers']] = $value;
            }

            // Fetch before issues because issues count depends on prs count.
            $value = $this->findData($addonUrl, 'open prs');
            if ($value !== '') {
                $addon[$headers['Open PRs']] = $value;
            }

            $value = $this->findData($addonUrl, 'total prs');
            if ($value !== '') {
                $addon[$headers['Total PRs']] = $value;
            }

            $value = $this->findData($addonUrl, 'open issues');
            if ($value !== '') {
                $addon[$headers['Open issues']] = $value;
            }

            $value = $this->findData($addonUrl, 'total issues');
            if ($value !== '') {
                $addon[$headers['Total issues']] = $value;
            }

            $ini = $this->getIniForAddon($addonUrl, $addon[$headers['Ini path']] ?? null);
        }

        // Detect and sum stats from mirror urls on other platform.
        $alternateUrls = trim($addon[$headers['Alternate urls']] ?? '');
        if (empty($alternateUrls)) {
            $alternateUrls = $this->detectMirrorUrls($addonUrl);
            if ($alternateUrls) {
                $addon[$headers['Alternate urls']] = $alternateUrls;
            }
        }
        if (!empty($alternateUrls)) {
            $this->sumMirrorStats($addon, $alternateUrls);
        }

        // Keep the previous stats that were not fetched.
        foreach (self::STAT_FIELDS as $field) {
            if (isset($headers[$field]) && $addon[$headers[$field]] === '') {
                $addon[$headers[$field]] = $currentAddon[$headers[$field]] ?? '';
            }
        }

        // Count the own commits of a fork, only when it changed.
        if (isset($headers['Fork commits'])) {
            $forkSource = $addon[$headers['Fork source']] ?? '';
            if ($forkSource === '') {
                $addon[$headers['Fork commits']] = '';
            } elseif (($currentAddon[$headers['Fork commits']] ?? '') === ''
                || ($currentAddon[$headers['Last update']] ?? '') !== ($addon[$headers['Last update']] ?? '')
            ) {
                $forkCommits = $this->countForkCommits($addonUrl, $forkSource, $alternateUrls);
                $addon[$headers['Fork commits']] = $forkCommits ?? ($currentAddon[$headers['Fork commits']] ?? '');
            }
        }

        if (empty($ini) && empty($addon[$headers['Ini path']])) {
            return $addon;
        }

        if (!is_string($ini)) {
            $this->log('[Invalid ini   ]' . ' ' . $addonName);
            return $addon;
        }

        // Skip HTML error pages received instead of INI content.
        if (preg_match('/^\s*</', $ini)) {
            $this->log('[No key in ini ]' . ' ' . $addonName);
            return $addon;
        }

        $ini = parse_ini_string($ini);
        if (empty($ini)) {
            $this->log('[No key in ini ]' . ' ' . $addonName);
            return $addon;
        }

        // Update each configured keys in the ini file.
        foreach ($this->mappingToUpdate as $typeKey => $typeValues) {
            if ($typeKey != 'common' && $typeKey != $this->type) {
                continue;
            }
            foreach ($typeValues as $iniKey => $header) {
                if (empty($header) || !isset($ini[$iniKey])) {
                    continue;
                }

                $iniValue = trim($ini[$iniKey]);

                // Manage exceptions.
                switch ($iniKey) {
                    // Keep the name when empty, and clean it.
                    case 'name':
                    case 'title':
                        if (empty($iniValue)) {
                            $iniValue = ($addon[$headers[$header]] ?? null) ?: $addonName;
                        }
                        $iniValue = str_ireplace([
                            ' plugin',
                            'plugin ',
                            ' module',
                            'module ',
                            ' theme',
                            'theme ',
                            ' widget',
                            'widget ',
                            ' public/admin',
                        ], '', $iniValue);
                        $addonName = $iniValue;
                        break;
                    // Remove the "v" and fill no version.
                    case 'version':
                        $iniValue = trim(ltrim($iniValue, 'vV'));
                        if ($iniValue == '') {
                            $iniValue = '-';
                        }
                        break;
                    // Clean lists.
                    case 'tags':
                    case 'required_plugins':
                    case 'optional_plugins':
                    case 'dependencies':
                        $iniValue = implode(', ', array_filter(array_map('trim', explode(',', $iniValue))));
                        break;
                }

                $addon[$headers[$header]] = $iniValue;
            }
        }

        // Manage some specificities.
        switch ($this->type) {
            case 'plugin':
                // Set if the plugin is upgradable.
                if (!empty($addon[$headers['Module']]) && empty($addon[$headers['Upgradable']])) {
                    $addon[$headers['Upgradable']] = 'Yes';
                }
                break;
            default:
                break;
        }

        $cleanName = $this->cleanAddonName($addonName);
        if (isset($omekaAddons[$cleanName])) {
            $addon[$headers['Omeka.org']] = $omekaAddons[$cleanName]['version'];
            $omekaAddons[$cleanName]['checked'] = true;
        }

        if ($currentAddon == $addon) {
            if ($this->options['logAllAddons']) {
                $this->log('[No update     ]' . ' ' . $addonName) . PHP_EOL;
                if ($this->options['debug']) {
                    $this->log('No update for addon');
                    $this->log($currentAddon);
                }
            }
        } else {
            $this->updatedAddons[] = $addonName;
            echo '[Updated       ]' . ' ' . $addonName . PHP_EOL;
            if ($this->options['debug']) {
                switch ($this->options['debugDiff']) {
                    case 'diff':
                        $this->log('Updated');
                        $this->log(array_diff_assoc($currentAddon, $addon));
                        $this->log(array_diff_assoc($addon, $currentAddon));
                        break;
                    case 'whole':
                        $this->log('Before');
                        $this->log($currentAddon);
                        $this->log('After');
                        $this->log($addon);
                        break;
                }
            }
        }

        return $addon;
    }

    /**
     * Reorder addons.
     *
     * @param array $addons
     * @return array
     */
    protected function order(array $addons)
    {
        if (empty($this->options['order'])) {
            return $addons;
        }

        // Get headers by name.
        $headers = array_flip($addons[0]);

        if ($this->options['debug']) {
            $this->log($headers);
        }

        $orders = is_array($this->options['order']) ? $this->options['order'] : [$this->options['order'] => 'asc'];

        // Check orders.
        foreach ($orders as $order => $sort) {
            if (!isset($headers[$order])) {
                $this->log(sprintf('ERROR: Order %s not found in headers.', $order));
                unset($orders[$order]);
            } else {
                $orders[$order] = strtolower($sort) === 'desc' ? -1 : 1;
            }
        }

        if (empty($this->options['order'])) {
            return $addons;
        }

        $compareAddons = function (array $addonA, array $addonB) use ($orders, $headers): int {
            foreach ($orders as $order => $sort) {
                $dataA = $addonA[$headers[$order]] ?? '';
                $dataB = $addonB[$headers[$order]] ?? '';
                if (($dataA && !$dataB)
                    || (!$dataA && $dataB)
                ) {
                    return $dataA ? -1 * $sort : 1 * $sort;
                } elseif ($order === 'Fork source') {
                    // Exception for fork: don't check url order, but presence
                    // or not (done above).
                    continue;
                } else {
                    $result = strnatcasecmp((string) $dataA, (string) $dataB);
                    if ($result) {
                        return $result * $sort;
                    }
                }
            }
            return 0;
        };

        unset($addons[0]);
        usort($addons, $compareAddons);

        array_unshift($addons, null);
        $addons[0] = array_keys($headers);

        return $addons;
    }

    /**
     * Filter false addons (students works, etc.).
     *
     * @param array $addons
     * @return array
     */
    protected function filterFalseAddons(array $addons)
    {
        if (empty($this->options['filterFalseAddons'])) {
            return $addons;
        }

        if (!file_exists($this->options['excludedUrlsPath'])) {
            return $addons;
        }

        $toExclude = array_filter(array_map('trim', explode("\n", file_get_contents($this->options['excludedUrlsPath']))));
        if (!count($toExclude)) {
            return $addons;
        }

        // Get headers by name.
        $headers = array_flip($addons[0]);
        $totalExcluded = 0;
        foreach ($addons as $key => $addon) {
            $url = $addon[$headers['Url']];
            if (in_array($url, $toExclude)) {
                unset($addons[$key]);
                ++$totalExcluded;
            }
        }

        if ($totalExcluded) {
            $this->log(sprintf('%d urls were excluded on a general list of %d urls.', $totalExcluded, count($toExclude)));
        } else {
            $this->log(sprintf('No url was excluded on a general list of %d urls.', count($toExclude)));
        }

        return array_values($addons);
    }

    /**
     * Filter duplicate addons.
     *
     * @param array $addons
     * @return array
     */
    protected function filterDuplicates(array $addons)
    {
        if (empty($this->options['filterDuplicates'])) {
            return $addons;
        }

        $total = count($addons);
        if ($total <= 1) {
            return $addons;
        }

        // Get headers by name.
        $headers = array_flip($addons[0]);
        $hasAlternateUrl = isset($headers['Alternate urls']);

        // Because the addons are ordered as we want (see option "order"), the
        // previous row is always kept when duplicate.

        $keptUrls = !empty($this->options['keptUrlsPath']) && file_exists($this->options['keptUrlsPath'])
            ? array_flip(array_filter(array_map('trim', explode("\n", file_get_contents($this->options['keptUrlsPath'])))))
            : [];

        $duplicates = 0;
        $unidentifiedForks = 0;
        $updatedForks = 0;

        // Store previous row for comparison.
        $previousKey = -1;
        $previousAddon = [];
        $previousUrl = '';
        $previousName = '';
        $previousCreationDate = '';
        $previousLastUpdate = '';
        $previousForkSource = '';
        $previousVersion = '';

        foreach ($addons as $key => $addon) {
            if ($key === 0) {
                continue;
            }

            $url = $addon[$headers['Url']];
            $name = $addon[$headers['Name']];
            $creationDate = $addon[$headers['Creation date']] ?? '';
            $lastUpdate = $addon[$headers['Last update']] ?? '';
            $version = $addon[$headers['Last version']] ?? '';
            $forkSource = $addon[$headers['Fork source']] ?? '';

            if ($name !== '' && $name === $previousName && isset($keptUrls[$url])) {
                $this->log(sprintf('Duplicate kept (listed): %1$s (%2$s)', $name, $url));
            } elseif ($name !== '' && $name === $previousName) {
                // A fork is kept when it has a newer version or enough own
                // commits, else it is a simple copy or a minor change.
                $forkCommits = $forkSource === '' ? '' : (string) ($addon[$headers['Fork commits']] ?? '');
                $isNewer = $version !== '' && version_compare($previousVersion, $version, '<');
                if ($forkCommits !== '' && ($isNewer || (int) $forkCommits >= self::MIN_FORK_COMMITS)) {
                    ++$updatedForks;
                    $this->log(sprintf('Duplicate fork kept (%3$s own commits): %1$s (%2$s)', $name, $url, $forkCommits));
                } elseif ($forkCommits !== '') {
                    ++$duplicates;
                    $this->log(sprintf('Duplicate fork removed (%3$s own commits): %1$s (%2$s)', $name, $url, $forkCommits));
                    if ($hasAlternateUrl && $previousKey >= 0) {
                        $this->appendAlternateUrl($addons[$previousKey], $headers, $url);
                    }
                    unset($addons[$key]);
                    continue;
                } elseif ($lastUpdate === $previousLastUpdate || $version === $previousVersion) {
                    ++$duplicates;
                    $this->log(sprintf('Duplicate fork removed (identical): %1$s (%2$s)', $name, $url));
                    // Store removed fork url as alternate of the kept addon.
                    if ($hasAlternateUrl && $previousKey >= 0) {
                        $this->appendAlternateUrl($addons[$previousKey], $headers, $url);
                    }
                    unset($addons[$key]);
                    continue;
                } elseif (!empty($this->options['filterFalseForks'])) {
                    if (version_compare($previousVersion, $version, '<') && !empty($this->options['keepUpdatedForks'])) {
                        ++$updatedForks;
                        $this->log(sprintf('Duplicate fork kept (different): %1$s (%2$s)', $name, $url));
                    } else {
                        ++$unidentifiedForks;
                        $this->log(sprintf('Duplicate fork removed (older): %1$s (%2$s)', $name, $url));
                        // Store removed fork url as alternate of the kept addon.
                        if ($hasAlternateUrl && $previousKey >= 0) {
                            $this->appendAlternateUrl($addons[$previousKey], $headers, $url);
                        }
                        unset($addons[$key]);
                        continue;
                    }
                }
            }

            $previousKey = $key;
            $previousAddon = $addon;
            $previousUrl = $url;
            $previousName = $name;
            $previousCreationDate = $creationDate;
            $previousLastUpdate = $lastUpdate;
            $previousVersion = $version;
            $previousForkSource = $forkSource;
        }

        if ($duplicates) {
            $this->log(sprintf('%d duplicate rows were removed (identical) and stored as alternates.', $duplicates));
        }
        if ($unidentifiedForks) {
            $this->log(sprintf('%d duplicate rows were removed (older forks) and stored as alternates.', $unidentifiedForks));
        }
        if ($updatedForks) {
            $this->log(sprintf('%d duplicate rows were kept (updated forks).', $updatedForks));
        }

        return array_values($addons);
    }

    /**
     * Merge cross-platform duplicates (same name on GitHub and GitLab).
     *
     * When two rows have the same name but different platforms, keep the
     * primary (most active), store the secondary url in "Alternate urls",
     * and sum numeric stats.
     *
     * @param array $addons
     * @return array
     */
    protected function mergeSyncedRepos(array $addons)
    {
        $headers = $this->headers;
        if (!isset($headers['Alternate urls'])) {
            return $addons;
        }

        $statFields = self::STAT_FIELDS;

        // Group by name and owner: a repository with the same name on another
        // platform is a mirror only when the owner is the same, else it may be
        // a fork or the original repository.
        $byName = [];
        foreach ($addons as $key => $addon) {
            if ($key === 0) continue;
            $name = $addon[$headers['Name']] ?? '';
            if ($name) {
                $owner = strtolower(explode('/', trim((string) parse_url($addon[$headers['Url']] ?? '', PHP_URL_PATH), '/'))[0]);
                $byName[$name . '|' . $owner][] = $key;
            }
        }

        $merged = 0;
        foreach ($byName as $nameOwner => $keys) {
            if (count($keys) < 2) continue;
            $name = strtok($nameOwner, '|');

            // Check if entries are on different platforms.
            $byPlatform = [];
            foreach ($keys as $key) {
                $url = $addons[$key][$headers['Url']] ?? '';
                if (strpos($url, 'github.com') !== false) {
                    $byPlatform['github'][] = $key;
                } elseif (strpos($url, 'gitlab.com') !== false) {
                    $byPlatform['gitlab'][] = $key;
                }
            }

            if (count($byPlatform) < 2) continue;

            // Cross-platform duplicate found. Pick primary by most
            // recent update, then highest version.
            $allKeys = array_merge(...array_values($byPlatform));
            usort($allKeys, function ($a, $b) use ($addons, $headers) {
                $dateA = $addons[$a][$headers['Last update']] ?? '';
                $dateB = $addons[$b][$headers['Last update']] ?? '';
                if ($dateA !== $dateB) return strcmp($dateB, $dateA);
                $verA = $addons[$a][$headers['Last version']] ?? '';
                $verB = $addons[$b][$headers['Last version']] ?? '';
                if ($verA !== $verB) return version_compare($verB, $verA);
                return 0;
            });

            $primaryKey = $allKeys[0];
            $secondaryKeys = array_slice($allKeys, 1);

            // Collect alternate urls and sum stats.
            $alternateUrls = array_filter(explode(',', trim($addons[$primaryKey][$headers['Alternate urls']] ?? '')));
            foreach ($secondaryKeys as $secKey) {
                $secUrl = trim($addons[$secKey][$headers['Url']] ?? '');
                if ($secUrl && !in_array($secUrl, $alternateUrls)) {
                    $alternateUrls[] = $secUrl;
                }
                // Also collect any alternate urls from the secondary.
                foreach (explode(',', trim($addons[$secKey][$headers['Alternate urls']] ?? '')) as $u) {
                    $u = trim($u);
                    if ($u && !in_array($u, $alternateUrls) && $u !== $addons[$primaryKey][$headers['Url']]) {
                        $alternateUrls[] = $u;
                    }
                }

                // Sum numeric stats.
                foreach ($statFields as $field) {
                    if (!isset($headers[$field])) continue;
                    $primaryVal = (int) ($addons[$primaryKey][$headers[$field]] ?? 0);
                    $secondaryVal = (int) ($addons[$secKey][$headers[$field]] ?? 0);
                    $addons[$primaryKey][$headers[$field]] = $primaryVal + $secondaryVal;
                }

                // Remove secondary row.
                $this->log(sprintf('Synced repo merged: %s (%s -> %s)',
                    $name, $addons[$secKey][$headers['Url']], $addons[$primaryKey][$headers['Url']]));
                unset($addons[$secKey]);
                $merged++;
            }

            $addons[$primaryKey][$headers['Alternate urls']] = implode(',', $alternateUrls);
        }

        if ($merged) {
            $this->log(sprintf('%d synced repos merged across platforms.', $merged));
        }

        return array_values($addons);
    }

    /**
     * Append a url to an addon's "Alternate urls" column, avoiding duplicates.
     *
     * @param array &$addon The addon row (modified in place).
     * @param array $headers The headers map.
     * @param string $url The url to append.
     */
    protected function appendAlternateUrl(array &$addon, array $headers, string $url): void
    {
        if (!isset($headers['Alternate urls'])) {
            return;
        }
        $existing = array_filter(array_map('trim', explode(',', trim($addon[$headers['Alternate urls']] ?? ''))));
        $url = trim($url);
        if ($url && !in_array($url, $existing) && $url !== trim($addon[$headers['Url']] ?? '')) {
            $existing[] = $url;
            $addon[$headers['Alternate urls']] = implode(',', $existing);
        }
    }

    /**
     * Detect mirror urls on the alternate platform.
     *
     * For a GitHub url, checks if a GitLab mirror exists (and vice versa).
     * Returns a comma-separated list of mirror urls, or empty string.
     *
     * @param string $addonUrl
     * @return string Comma-separated alternate urls, or ''.
     */
    protected function detectMirrorUrls(string $addonUrl): string
    {
        static $runtimeCache = [];
        if (array_key_exists($addonUrl, $runtimeCache)) {
            return $runtimeCache[$addonUrl];
        }

        // Check persistent cache first.
        if ($this->isMirrorUrlCached($addonUrl)) {
            $result = $this->mirrorUrlsCache[$addonUrl];
            $runtimeCache[$addonUrl] = $result;
            return $result;
        }

        $server = strtolower(parse_url($addonUrl, PHP_URL_HOST));
        $path = trim(parse_url($addonUrl, PHP_URL_PATH), '/');

        if ($server === 'github.com') {
            $mirrorUrl = 'https://gitlab.com/' . $path;
            // Quick check if GitLab mirror exists (single attempt, no retry).
            $encodedProject = self::encodeGitLabPath($path);
            $apiUrl = 'https://gitlab.com/api/v4/projects/' . $encodedProject;
            $response = $this->curl($apiUrl, [], false, 1);
            if (!empty($response) && !empty($response->id)) {
                $runtimeCache[$addonUrl] = $mirrorUrl;
                $this->addMirrorUrl($addonUrl, $mirrorUrl);
                return $mirrorUrl;
            }
        } elseif ($server === 'gitlab.com') {
            $mirrorUrl = 'https://github.com/' . $path;
            // Quick check if GitHub mirror exists.
            $parts = explode('/', $path, 2);
            $owner = $parts[0] ?? '';
            $name = $parts[1] ?? '';
            if ($owner && $name) {
                $token = $this->options['token']['api.github.com'] ?? '';
                if (!empty($token)) {
                    $query = '{ repository(owner: "' . $owner . '", name: "' . $name . '") { url } }';
                    $response = $this->curlGraphQL($query);
                    if (!empty($response->data->repository->url)) {
                        $runtimeCache[$addonUrl] = $mirrorUrl;
                        $this->addMirrorUrl($addonUrl, $mirrorUrl);
                        return $mirrorUrl;
                    }
                } else {
                    $apiUrl = 'https://api.github.com/repos/' . $owner . '/' . $name;
                    $response = $this->curl($apiUrl, [], false, 1);
                    if (!empty($response) && !empty($response->html_url)) {
                        $runtimeCache[$addonUrl] = $mirrorUrl;
                        $this->addMirrorUrl($addonUrl, $mirrorUrl);
                        return $mirrorUrl;
                    }
                }
            }
        }

        $runtimeCache[$addonUrl] = '';
        $this->addMirrorUrl($addonUrl, '');
        return '';
    }

    /**
     * Fetch stats from alternate/mirror urls and sum them into the addon row.
     *
     * Only the mirrors are summed: the alternate urls may be forks too.
     *
     * @param array &$addon The addon row (modified in place).
     * @param string $alternateUrls Comma-separated mirror urls.
     */
    protected function sumMirrorStats(array &$addon, string $alternateUrls): void
    {
        $headers = $this->headers;
        $statFields = self::STAT_FIELDS;
        $addonUrl = trim($addon[$headers['Url']] ?? '', '/ ');

        foreach (explode(',', $alternateUrls) as $mirrorUrl) {
            $mirrorUrl = trim($mirrorUrl);
            if (empty($mirrorUrl) || !self::isMirrorUrl($addonUrl, $mirrorUrl)) continue;

            $server = strtolower(parse_url($mirrorUrl, PHP_URL_HOST));

            // Fetch stats from the mirror.
            $mirrorStats = [];
            if ($server === 'github.com') {
                // Use GraphQL if available.
                $graphqlData = $this->fetchAddonGraphQL($mirrorUrl);
                if ($graphqlData !== null) {
                    $mirrorStats = $graphqlData;
                } else {
                    // REST fallback: get basic stats from repo endpoint.
                    $path = trim(parse_url($mirrorUrl, PHP_URL_PATH), '/');
                    $apiUrl = 'https://api.github.com/repos/' . $path;
                    $response = $this->curl($apiUrl, [], false);
                    if (!empty($response) && !empty($response->stargazers_count)) {
                        $mirrorStats['Stars'] = $response->stargazers_count ?? 0;
                        $mirrorStats['Forks'] = $response->forks_count ?? 0;
                        $mirrorStats['Watchers'] = $response->subscribers_count ?? 0;
                    }
                }
            } elseif ($server === 'gitlab.com') {
                $path = trim(parse_url($mirrorUrl, PHP_URL_PATH), '/');
                $encodedProject = self::encodeGitLabPath($path);
                $apiUrl = 'https://gitlab.com/api/v4/projects/' . $encodedProject;
                $response = $this->curl($apiUrl, [], false);
                if (!empty($response) && !empty($response->id)) {
                    $mirrorStats['Stars'] = $response->star_count ?? 0;
                    $mirrorStats['Forks'] = $response->forks_count ?? 0;
                    $mirrorStats['Open issues'] = $response->open_issues_count ?? 0;
                    // The totals too, else the open ones may exceed them.
                    foreach (['Total issues', 'Open PRs', 'Total PRs'] as $field) {
                        $value = $this->findData($mirrorUrl, strtolower($field));
                        if ($value !== '' && $value !== null) {
                            $mirrorStats[$field] = (int) $value;
                        }
                    }
                }
            }

            // A copy of a fork on another platform is not declared as a fork,
            // but its mirror may be.
            if (isset($headers['Fork source'])
                && ($addon[$headers['Fork source']] ?? '') === ''
                && !empty($mirrorStats['Fork source'])
            ) {
                $addon[$headers['Fork source']] = $mirrorStats['Fork source'];
            }

            // Sum stats into the addon row, only when the stat of the main repo
            // was fetched.
            foreach ($statFields as $field) {
                if (!isset($headers[$field]) || !isset($mirrorStats[$field])) continue;
                if (($addon[$headers[$field]] ?? '') === '') continue;
                $current = (int) ($addon[$headers[$field]] ?? 0);
                $mirror = (int) ($mirrorStats[$field] ?? 0);
                if ($mirror > 0) {
                    $addon[$headers[$field]] = $current + $mirror;
                }
            }
        }
    }

    /**
     * Helper to check files.
     *
     * @param string $source
     * @param string $destination
     * @return bool
     */
    protected function checkFiles($source, $destination)
    {
        if (!is_file($source) || !is_readable($source)) {
            $this->log(sprintf('The source file "%s" is not readable.', $source));
            return false;
        }

        if (is_file($destination) && !is_writeable($destination)) {
            $this->log(sprintf('The destination file "%s" is not writeable.', $destination));
            return false;
        }

        if (!is_file($destination) && !is_writeable(dirname($destination))) {
            $this->log(sprintf('The directory "%s" is not writeable.', dirname($destination)));
            return false;
        }

        return true;
    }

    /**
     * Helper to get the list of addons on Omeka.org.
     *
     * Adapted from the plugin Escher.
     * @link https://github.com/AcuGIS/Escher/blob/master/controllers/IndexController.php
     *
     * @return array
     */
    protected function fetchOmekaAddons()
    {
        switch ($this->type) {
            case 'plugin':
                $source = 'https://omeka.org/classic/plugins/';
                break;
            case 'theme':
                $source = 'https://omeka.org/classic/themes/';
                break;
            default:
                return [];
        }

        $html = file_get_contents($source);
        if (empty($html)) {
            $this->log(sprintf('[Update] Unable to fetch %s.', $source));
            return [];
        }

        libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $doc->loadHTML($html);
        $xpath = new DOMXPath($doc);

        $addons = [];
        $entries = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " addon-entry ")]');
        foreach ($entries as $entry) {
            $addonName = trim($xpath->evaluate('string(.//div[@class="addon-meta"]/h4)', $entry));
            if ($addonName === '') {
                continue;
            }
            $version = trim(preg_replace(
                '~^.*?:\s*~',
                '',
                $xpath->evaluate('string(.//div[@class="download"]/span[@class="version"])', $entry)
            ));
            $cleanName = $this->cleanAddonName($addonName);
            $addons[$cleanName] = [
                'name' => $addonName,
                'url' => trim($xpath->evaluate('string(.//div[@class="download"]/a/@href)', $entry)),
                'version' => $version,
            ];
        }

        if (!$addons) {
            $this->log(sprintf('[Update] No addon found on %s: check the page format.', $source));
        }

        return $addons;
    }

    /**
     * Clean an addon name to simplify matching.
     *
     * @param string $name
     * @return string
     */
    protected function cleanAddonName($name)
    {
        // Manage exceptions with non standard characters (avoid duplicates).
        $addonName = str_replace(['+', '👍', '🖒'], ['Plus', 'Like', 'Like'], $name);

        $cleanName = str_ireplace(
            ['plugin', 'module', 'theme'],
            ['', '', ''],
            preg_replace('~[^0-9a-z]~i', '', strtolower($addonName))
        );

        // Manage exception on Omeka.org.
        $exceptions = [
            'neatlinewidgetsimiletimeline' => 'neatlinesimiletimeline',
            'neatlinewidgettext' => 'neatlinetext',
            'neatlinewidgetwaypoints' => 'neatlinewaypoints',
            'replacedctitleinallpublicadminviews' => 'replacedctitleinallviews',
            'sitemap2' => 'xmlsitemap',
            'vracore' => 'vracoreelementset',
            'pbcore' => 'pbcoreelementset',
            'media' => 'html5media',
        ];

        return $exceptions[$cleanName] ?? $cleanName;
    }

    /**
     * Clean an addon name keeping case to simplify matching.
     *
     * @param string $name
     * @return string
     */
    protected function cleanAddonNameWithCase($name)
    {
        // Manage exceptions with non standard characters (avoid duplicates).
        $addonName = str_replace(['+', '👍', '🖒'], ['Plus', 'Like', 'Like'], $name);

        $cleanName = str_ireplace(
            ['plugin', 'module', 'theme'],
            ['', '', ''],
            preg_replace('~[^0-9a-zA-Z]~i', '', $addonName)
        );

        // Manage exception on Omeka.org.
        $exceptions = [
            'neatlinewidgetsimiletimeline' => 'NeatlineSimileTimeline',
            'neatlinewidgettext' => 'NeatlineText',
            'neatlinewidgetwaypoints' => 'NeatlineWaypoints',
            'replacedctitleinallpublicadminviews' => 'ReplacedcTitleInAllViews',
            'sitemap2' => 'XmlSitemap',
            'vracore' => 'VraCoreElementSet',
            'pbcore' => 'PBCore-Element-Set',
            'media' => 'Html5Media',
        ];

        return $exceptions[strtolower($cleanName)] ?? $cleanName;
    }

    /**
     * Convert a hyphenated string to PascalCase, preserving existing mixed case.
     *
     * For example:
     * - "agile-theme-tools" becomes "AgileThemeTools"
     * - "Omeka-S-module-AdvancedSearch" becomes "OmekaSModuleAdvancedSearch"
     * - "AgileThemeTools" (no hyphens) stays "AgileThemeTools"
     *
     * @param string $name
     * @return string
     */
    protected function hyphenatedToPascalCase($name)
    {
        // Handle underscores too for consistency.
        $words = preg_split('/[-_]+/', $name);
        $result = '';
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }
            // If word is all lowercase, capitalize first letter.
            // If word already has mixed case (like "AdvancedSearch"), preserve it.
            if ($word === strtolower($word)) {
                $result .= ucfirst($word);
            } else {
                $result .= $word;
            }
        }
        return $result;
    }

    protected function extractNamespaceFromProjectName($projectName)
    {
        if (!$projectName) {
            return (string) $projectName;
        }

        // Exceptions.
        $exceptions = [
            'UpgradeToOmekaS' => 'UpgradeToOmekaS',
            'Omeka-plugin-UpgradeToOmekaS' => 'UpgradeToOmekaS',
            'UpgradeFromOmekaClassic' => 'UpgradeFromOmekaClassic',
            'Omeka-S-module-UpgradeFromOmekaClassic' => 'UpgradeFromOmekaClassic',
            'OmekaSModuleBootstrap' => 'OmekaSModuleBootstrap',
            'omeka-s-theme-omekalia' => 'omekalia',
            'omekalia' => 'omekalia',
        ];
        if (isset($exceptions[$projectName])) {
            return $exceptions[$projectName];
        }

        // Convert hyphenated project name to PascalCase first to preserve proper casing.
        // GitHub project names are typically lowercase with hyphens.
        $pascalName = $this->hyphenatedToPascalCase($projectName);

        // Remove common Omeka prefixes/suffixes (case-insensitive).
        $cleanName = str_ireplace(
            ['OmekaS', 'Omeka'],
            ['', ''],
            $pascalName
        );

        $name = $this->cleanAddonNameWithCase($cleanName);
        return str_replace('-', '', $name);
    }

    /**
     * Get a data from the repository.
     *
     * @param string $addonUrl
     * @param string $dataToFind
     * @param string $isRecursive
     * @return string
     */
    protected function findData($addonUrl, $dataToFind, $isRecursive = false)
    {
        // The cache is in curl().

        $project = trim(parse_url($addonUrl, PHP_URL_PATH), '/');
        $server = strtolower(parse_url($addonUrl, PHP_URL_HOST));
        switch ($server) {
            case 'github.com':
                $projectParts = explode('/', $project, 2);
                $user = $projectParts[0];
                $projectName = $projectParts[1] ?? '';
                $url = 'https://api.github.com/repos/' . $user . '/' . $projectName;
                $response = $this->curl($url);
                break;
            case 'gitlab.com':
                // GitLab API requires URL-encoded project path.
                $encodedProject = self::encodeGitLabPath($project);
                $url = 'https://gitlab.com/api/v4/projects/' . $encodedProject;
                $response = $this->curl($url);
                $projectName = basename($project);
                break;
            default:
                $response = '';
                break;
        }

        if (empty($response)) {
            return '';
        }

        switch ($server) {
            case 'github.com':
                switch ($dataToFind) {
                    case 'creation date':
                        return $response->created_at;

                    case 'last update':
                        return $response->fork
                            ? $response->updated_at
                            : $response->pushed_at;

                    case 'last activity':
                        return $response->updated_at;

                    case 'fork source':
                        if (!$response->fork) {
                            return $isRecursive ? $addonUrl : '';
                        }
                        return $this->findData($response->parent->html_url, $dataToFind, true);

                    case 'last released zip':
                        // Don't use url path with "latest" to avoid a request.
                        // $apiUrl = 'https://api.github.com/repos/' . $user . '/' . $projectName . '/releases/latest';
                        $apiUrl = 'https://api.github.com/repos/' . $user . '/' . $projectName . '/releases?per_page=100';
                        $content = $this->curl($apiUrl, [], false);
                        if (empty($content) || $content === 'Not Found') {
                            return '';
                        }
                        // The latest from the list is always the first result.
                        $content = reset($content);
                        if (empty($content) || empty($content->assets)) {
                            return '';
                        }
                        return $content->assets[0]->browser_download_url;

                    case 'directory name':
                        // The directory name must be the namespace.
                        return $this->extractNamespaceFromProjectName($projectName);

                    case 'count versions':
                        // Paginate through all releases.
                        $baseUrl = 'https://api.github.com/repos/' . $user . '/' . $projectName . '/releases?per_page=100';
                        $allReleases = $this->fetchAllGitHubPages($baseUrl);
                        return count($allReleases);

                    case 'total downloads':
                        // Paginate through all releases.
                        $baseUrl = 'https://api.github.com/repos/' . $user . '/' . $projectName . '/releases?per_page=100';
                        $allReleases = $this->fetchAllGitHubPages($baseUrl);
                        $counts = [];
                        // Take the fact that some addons, like Mirador,
                        // include some dependencies zipped in some releases.
                        // Furthermore, some addons, like Log, have multiple
                        // files for different versions of php.
                        // So filter files in each release with the name of the
                        // addon + optional version number + optional extension
                        // + zip only.
                        $namespace = $this->extractNamespaceFromProjectName($projectName);
                        foreach ($allReleases as $release) {
                            // The function array_column() supports objects.
                            $counts[] = array_sum(array_column(
                                self::filterReleaseZips($namespace, (string) $release->tag_name, $release->assets ?? []),
                                'download_count'
                            ));
                        }
                        return array_sum($counts);

                    case 'stars':
                        return $response->stargazers_count ?? '';

                    case 'forks':
                        return $response->forks_count ?? '';

                    case 'watchers':
                        return $response->subscribers_count ?? '';

                    case 'count tags':
                        return $this->curlCount('https://api.github.com/repos/' . $user . '/' . $projectName . '/tags?per_page=1');

                    case 'open prs':
                        return $this->curlCount('https://api.github.com/repos/' . $user . '/' . $projectName . '/pulls?state=open&per_page=1');

                    case 'total prs':
                        return $this->curlCount('https://api.github.com/repos/' . $user . '/' . $projectName . '/pulls?state=all&per_page=1');

                    case 'open issues':
                        // GitHub open_issues_count includes prs, so subtract open prs.
                        $openPrs = $this->findData($addonUrl, 'open prs');
                        $openIssuesWithPrs = $response->open_issues_count ?? 0;
                        if ($openPrs === '' || $openIssuesWithPrs === '') {
                            return '';
                        }
                        return max(0, (int) $openIssuesWithPrs - (int) $openPrs);

                    case 'total issues':
                        // GitHub /issues includes prs, so subtract total prs.
                        $totalPrs = $this->findData($addonUrl, 'total prs');
                        $totalIssuesWithPrs = $this->curlCount('https://api.github.com/repos/' . $user . '/' . $projectName . '/issues?state=all&per_page=1');
                        if ($totalPrs === '' || $totalIssuesWithPrs === '') {
                            return '';
                        }
                        return max(0, (int) $totalIssuesWithPrs - (int) $totalPrs);

                    default:
                        return '';
                }

            case 'gitlab.com':
                $encodedProject = self::encodeGitLabPath($project);
                switch ($dataToFind) {
                    case 'creation date':
                        return $response->created_at ?? '';

                    case 'last update':
                        return $response->last_activity_at ?? '';

                    case 'last activity':
                        return $response->last_activity_at ?? '';

                    case 'fork source':
                        if (empty($response->forked_from_project)) {
                            return $isRecursive ? $addonUrl : '';
                        }
                        return $this->findData($response->forked_from_project->web_url, $dataToFind, true);

                    case 'last released zip':
                        $apiUrl = 'https://gitlab.com/api/v4/projects/' . $encodedProject . '/releases?per_page=100';
                        $content = $this->curl($apiUrl, [], false);
                        if (empty($content) || !is_array($content)) {
                            return '';
                        }
                        // The latest release is the first in the list.
                        $release = reset($content);
                        if (empty($release) || empty($release->assets)) {
                            return '';
                        }
                        // Prefer the release asset link (full package zip with
                        // vendor/); "sources" is the git archive without
                        // vendor/.
                        if (!empty($release->assets->links)) {
                            foreach ($release->assets->links as $link) {
                                if (substr($link->name ?? '', -4) === '.zip' || substr($link->url ?? '', -4) === '.zip') {
                                    return $link->url;
                                }
                            }
                        }
                        if (!empty($release->assets->sources)) {
                            foreach ($release->assets->sources as $source) {
                                if (($source->format ?? '') === 'zip') {
                                    return $source->url;
                                }
                            }
                        }
                        return '';

                    case 'directory name':
                        return $this->extractNamespaceFromProjectName($projectName);

                    case 'count versions':
                        $apiUrl = 'https://gitlab.com/api/v4/projects/' . $encodedProject . '/releases?per_page=100';
                        $allReleases = $this->fetchAllGitLabPages($apiUrl);
                        return count($allReleases);

                    case 'total downloads':
                        // GitLab does not provide download counts via API.
                        // Return 0 or could try to get from project statistics.
                        return 0;

                    case 'stars':
                        return $response->star_count ?? '';

                    case 'forks':
                        return $response->forks_count ?? '';

                    case 'watchers':
                        // GitLab does not provide a watchers/subscribers count:
                        // 0 allows to sum the watchers of the mirror.
                        return 0;

                    case 'count tags':
                        return $this->curlCount('https://gitlab.com/api/v4/projects/' . $encodedProject . '/repository/tags?per_page=1');

                    case 'open issues':
                        return $response->open_issues_count ?? '';

                    case 'total issues':
                        $apiUrl = 'https://gitlab.com/api/v4/projects/' . $encodedProject . '/issues_statistics';
                        $stats = $this->curl($apiUrl, [], false);
                        if (!empty($stats) && !empty($stats->statistics) && !empty($stats->statistics->counts)) {
                            return $stats->statistics->counts->all ?? '';
                        }
                        return '';

                    case 'open prs':
                        return $this->curlCount('https://gitlab.com/api/v4/projects/' . $encodedProject . '/merge_requests?state=opened&per_page=1');

                    case 'total prs':
                        return $this->curlCount('https://gitlab.com/api/v4/projects/' . $encodedProject . '/merge_requests?per_page=1');

                    default:
                        return '';
                }

            default:
                return '';
        }
    }

    /**
     * Helper to get the response of a web service with retry logic.
     *
     * @param string $url
     * @param array $headers
     * @param bool $messageResponse
     * @param int $maxRetries Maximum number of retry attempts for network errors.
     * @return array The array may contain standard objects at any level.
     */
    protected function curl($url, $headers = [], $messageResponse = true, $maxRetries = 3)
    {
        static $data = [];

        if (isset($data[$url])) {
            return $data[$url];
        }

        if ($this->isRateLimited($url)) {
            return [];
        }

        // Avoid processing multiple times the same url with the same issue.
        $data[$url] = [];

        $server = strtolower(parse_url($url, PHP_URL_HOST));

        // Use GitHub-specific user agent for GitHub API, browser-like for others.
        if (strpos($server, 'github') !== false) {
            $userAgent = 'Daniel-KM/UpgradeToOmekaS';
            $headers[] = 'Accept: application/vnd.github+json';
            $headers[] = 'X-GitHub-Api-Version: 2022-11-28';
            if (!empty($this->options['token'][$server])) {
                $headers[] = 'Authorization: token ' . $this->options['token'][$server];
            }
        } elseif (strpos($server, 'gitlab') !== false) {
            $userAgent = 'Daniel-KM/UpgradeToOmekaS';
            if (!empty($this->options['token']['gitlab.com'])) {
                $headers[] = 'PRIVATE-TOKEN: ' . $this->options['token']['gitlab.com'];
            }
        } else {
            $userAgent = 'Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/135.0';
        }
        $headers = array_unique($headers);

        // Retry loop with exponential backoff.
        $attempt = 0;
        $response = false;
        $curlError = '';
        $httpCode = 0;

        while ($attempt < $maxRetries) {
            $attempt++;

            // Follow redirects (renamed or moved repositories) manually, only
            // to the same host over https: the token headers are custom ones,
            // so curl would send them to any other host too.
            $requestUrl = $url;
            $redirects = 0;
            do {
                $curl = curl_init();
                curl_setopt($curl, CURLOPT_URL, $requestUrl);
                curl_setopt($curl, CURLOPT_USERAGENT, $userAgent);
                curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
                // Timeout to avoid blocking on slow/unresponsive servers.
                curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 10);
                curl_setopt($curl, CURLOPT_TIMEOUT, 30);

                if ($headers) {
                    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
                }

                $responseHeaders = [];
                curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($curl, $line) use (&$responseHeaders) {
                    $responseHeaders[] = $line;
                    return strlen($line);
                });

                $response = curl_exec($curl);
                $curlError = curl_error($curl);
                $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
                $redirectUrl = (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL);
                curl_close($curl);

                $isRedirect = in_array($httpCode, [301, 302, 307, 308], true)
                    && $redirectUrl !== ''
                    && parse_url($redirectUrl, PHP_URL_SCHEME) === 'https'
                    && strtolower((string) parse_url($redirectUrl, PHP_URL_HOST)) === $server;
                if ($isRedirect) {
                    $requestUrl = $redirectUrl;
                }
            } while ($isRedirect && ++$redirects <= 5);

            // Rate limit: pause as requested by the server, if not too long.
            $retryAfter = in_array($httpCode, [403, 429], true) ? self::retryAfter($responseHeaders) : null;
            if ($retryAfter !== null) {
                if ($retryAfter > self::MAX_RETRY_AFTER || $attempt >= $maxRetries) {
                    $this->setRateLimited($url, $retryAfter, $httpCode);
                    break;
                }
                $this->log(sprintf('[Rate limit   ] %s (HTTP %d): pause %ds.', $url, $httpCode, $retryAfter));
                sleep($retryAfter);
                continue;
            }

            // Success - break out of retry loop.
            if ($response !== false && empty($curlError) && $httpCode >= 200 && $httpCode < 500 && $httpCode !== 429) {
                break;
            }

            // Network error or server error (5xx) - retry with backoff.
            if ($attempt < $maxRetries) {
                $sleepTime = pow(2, $attempt); // Exponential backoff: 2, 4, 8 seconds.
                if ($this->options['debug'] || $attempt > 1) {
                    $this->log(sprintf(
                        '[Retry] Attempt %d/%d failed for %s (HTTP %d, error: %s). Retrying in %ds...',
                        $attempt,
                        $maxRetries,
                        $url,
                        $httpCode,
                        $curlError ?: 'none',
                        $sleepTime
                    ));
                }
                sleep($sleepTime);
            }
        }

        if ($curlError) {
            $this->log(sprintf('Curl error for url %s after %d attempts: %s', $url, $attempt, $curlError));
            return [];
        }

        if ($response === false) {
            $this->log(sprintf('No response from curl for url %s after %d attempts.', $url, $attempt));
            return [];
        }

        // All api are json.
        $output = json_decode($response);
        if (empty($output)) {
            // A valid empty json (no release, no tag, last page) is not an
            // error. Don't log 404 either (common for non-existent files).
            if ($output !== null && $httpCode >= 200 && $httpCode < 300) {
                if ($this->options['debug']) {
                    $this->log(sprintf('[No data      ] %s', $url));
                }
            } elseif ($httpCode !== 404) {
                $this->log(sprintf('Unexpected response for url %s (HTTP %d).', $url, $httpCode));
            }
            return [];
        }

        if (!(is_array($output) || is_object($output))) {
            $this->log(sprintf('Response from curl is not an array or an object for url %s.', $url));
            return [];
        }

        // Check for api error messages (GitHub and other use 'message' field).
        if (is_object($output) && !empty($output->message)) {
            // Check for GitHub rate limit error.
            if (strpos($output->message, 'API rate limit exceeded') !== false) {
                $this->log('GitHub API rate limit exceeded. Add a token to _data/token_github.txt for higher limits.');
                // Wait and retry for rate limit.
                if ($attempt < $maxRetries) {
                    $this->log('[Rate limit] Waiting 60 seconds before retry...');
                    sleep(60);
                    unset($data[$url]);
                    return $this->curl($url, $headers, $messageResponse, $maxRetries - $attempt);
                }
            } elseif (strpos($output->message, 'secondary rate limit') !== false) {
                // GitHub secondary rate limit - wait longer.
                $this->log('[Secondary rate limit] Waiting 120 seconds...');
                sleep(120);
                unset($data[$url]);
                return $this->curl($url, $headers, $messageResponse, $maxRetries - $attempt);
            } elseif ($messageResponse) {
                $this->log(sprintf('Error on url %1$s: %2$s.', $url, $output->message));
            }
            return [];
        } elseif (is_array($output) && !empty($output['message'])) {
            if (strpos($output['message'], 'API rate limit exceeded') !== false) {
                $this->log('GitHub API rate limit exceeded. Add a token to _data/token_github.txt for higher limits.');
            } elseif ($messageResponse) {
                $this->log(sprintf('Error on url %1$s: %2$s.', $url, $output['message']));
            }
            return [];
        }

        $data[$url] = $output;

        return $output;
    }

    /**
     * Get the total count of items from a paginated API endpoint.
     *
     * For GitHub, parses the Link header to find the last page number.
     * For GitLab, reads the X-Total header.
     *
     * @param string $url The API URL (should include per_page=1).
     * @return int|string The total count, or '' if unavailable.
     */
    protected function curlCount($url)
    {
        static $data = [];

        if (isset($data[$url])) {
            return $data[$url];
        }

        if ($this->isRateLimited($url)) {
            return '';
        }

        $data[$url] = '';

        $server = strtolower(parse_url($url, PHP_URL_HOST));

        if (strpos($server, 'github') !== false) {
            $userAgent = 'Daniel-KM/UpgradeToOmekaS';
            $headers = [
                'Accept: application/vnd.github+json',
                'X-GitHub-Api-Version: 2022-11-28',
            ];
            if (!empty($this->options['token'][$server])) {
                $headers[] = 'Authorization: token ' . $this->options['token'][$server];
            }
        } elseif (strpos($server, 'gitlab') !== false) {
            $userAgent = 'Daniel-KM/UpgradeToOmekaS';
            $headers = [];
            if (!empty($this->options['token']['gitlab.com'])) {
                $headers[] = 'PRIVATE-TOKEN: ' . $this->options['token']['gitlab.com'];
            }
        } else {
            $userAgent = 'Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/135.0';
            $headers = [];
        }

        $maxRetries = 3;
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $responseHeaders = [];
            $curl = curl_init();
            curl_setopt($curl, CURLOPT_URL, $url);
            curl_setopt($curl, CURLOPT_USERAGENT, $userAgent);
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($curl, CURLOPT_TIMEOUT, 30);
            if ($headers) {
                curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
            }
            // Capture response headers.
            curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($ch, $header) use (&$responseHeaders) {
                $len = strlen($header);
                $parts = explode(':', $header, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            });

            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_error($curl);
            curl_close($curl);

            // Rate limit: pause as requested by the server, if not too long.
            $retryAfter = in_array($httpCode, [403, 429], true)
                ? self::retryAfter(array_map(fn ($k, $v) => $k . ': ' . $v, array_keys($responseHeaders), $responseHeaders))
                : null;
            if ($retryAfter === null) {
                break;
            }
            if ($retryAfter > self::MAX_RETRY_AFTER || $attempt >= $maxRetries) {
                $this->setRateLimited($url, $retryAfter, $httpCode);
                break;
            }
            $this->log(sprintf('[Rate limit   ] %s (HTTP %d): pause %ds.', $url, $httpCode, $retryAfter));
            sleep($retryAfter);
        }

        if ($curlError || $httpCode < 200 || $httpCode >= 400) {
            return '';
        }

        // GitHub: parse Link header for last page.
        if (strpos($server, 'github') !== false) {
            if (!empty($responseHeaders['link'])) {
                if (preg_match('/[?&]page=(\d+)>;\s*rel="last"/', $responseHeaders['link'], $matches)) {
                    $data[$url] = (int) $matches[1];
                    return $data[$url];
                }
            }
            // No Link header means 0 or 1 result. Check the response body.
            $body = json_decode($response);
            $data[$url] = is_array($body) ? count($body) : 0;
            return $data[$url];
        }

        // GitLab: read X-Total header (0 is a valid count).
        if (isset($responseHeaders['x-total']) && is_numeric($responseHeaders['x-total'])) {
            $data[$url] = (int) $responseHeaders['x-total'];
            return $data[$url];
        }

        return '';
    }

    /**
     * Send a GraphQL query to the GitHub API.
     *
     * Requires a GitHub token (GraphQL API does not support unauthenticated
     * requests).
     *
     * @param string $query The GraphQL query string.
     * @param bool $allowPartial When true, return the response even if
     *   it contains errors alongside valid data (useful for batched
     *   queries where some repos may fail).
     * @return object|null The decoded response, or null on error.
     */
    protected function curlGraphQL(string $query, bool $allowPartial = false): ?object
    {
        $token = $this->options['token']['api.github.com'] ?? '';
        if (empty($token)) {
            return null;
        }

        $url = 'https://api.github.com/graphql';
        $payload = json_encode(['query' => $query]);

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($curl, CURLOPT_TIMEOUT, 60);
        curl_setopt($curl, CURLOPT_USERAGENT, 'Daniel-KM/UpgradeToOmekaS');
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: bearer ' . $token,
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ]);

        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($curlError || $response === false || $httpCode !== 200) {
            if ($this->options['debug']) {
                $this->log(sprintf('[GraphQL] Error: HTTP %d, %s', $httpCode, $curlError ?: 'unknown'));
            }
            return null;
        }

        $output = json_decode($response);
        if (empty($output)) {
            return null;
        }

        // Handle GraphQL-level errors.
        if (!empty($output->errors)) {
            $msg = $output->errors[0]->message ?? 'unknown error';
            if (stripos($msg, 'rate limit') !== false) {
                $this->log('[GraphQL] Rate limit exceeded. Waiting 60 seconds...');
                sleep(60);
                return $this->curlGraphQL($query, $allowPartial);
            }
            // In batch mode, partial data alongside errors is valid.
            if ($allowPartial && !empty($output->data)) {
                if ($this->options['debug']) {
                    $this->log(sprintf('[GraphQL] Partial error: %s', $msg));
                }
                return $output;
            }
            if ($this->options['debug']) {
                $this->log(sprintf('[GraphQL] Error: %s', $msg));
            }
            return null;
        }

        return $output;
    }

    /**
     * Fetch all addon data from a GitHub repository using a single GraphQL query.
     *
     * Returns an associative array keyed by CSV header names, or null if GraphQL
     * is not available (no token) or the repository is not on GitHub.
     *
     * @param string $addonUrl The addon URL (e.g. https://github.com/owner/repo).
     * @return array|null All addon data, or null to fall back to REST.
     */
    protected function fetchAddonGraphQL(string $addonUrl): ?array
    {
        if (array_key_exists($addonUrl, $this->graphqlCache)) {
            return $this->graphqlCache[$addonUrl];
        }

        $server = strtolower(parse_url($addonUrl, PHP_URL_HOST));
        if ($server !== 'github.com') {
            $this->graphqlCache[$addonUrl] = null;
            return null;
        }

        $token = $this->options['token']['api.github.com'] ?? '';
        if (empty($token)) {
            $this->graphqlCache[$addonUrl] = null;
            return null;
        }

        $project = trim(parse_url($addonUrl, PHP_URL_PATH), '/');
        $parts = explode('/', $project, 2);
        $owner = $parts[0] ?? '';
        $name = $parts[1] ?? '';
        if (empty($owner) || empty($name)) {
            $this->graphqlCache[$addonUrl] = null;
            return null;
        }

        $iniPath = str_replace(DIRECTORY_SEPARATOR, '/', $this->args['ini']);

        $query = <<<GRAPHQL
            {
              repository(owner: "{$owner}", name: "{$name}") {
                createdAt
                updatedAt
                pushedAt
                isFork
                isArchived
                parent { url }
                stargazerCount
                forkCount
                watchers { totalCount }
                openIssues: issues(states: OPEN) { totalCount }
                closedIssues: issues(states: CLOSED) { totalCount }
                openPRs: pullRequests(states: OPEN) { totalCount }
                closedPRs: pullRequests(states: CLOSED) { totalCount }
                mergedPRs: pullRequests(states: MERGED) { totalCount }
                releases(first: 100, orderBy: {field: CREATED_AT, direction: DESC}) {
                  totalCount
                  nodes {
                    tagName
                    releaseAssets(first: 50) {
                      nodes { name downloadCount downloadUrl }
                    }
                  }
                }
                tags: refs(refPrefix: "refs/tags/") { totalCount }
                iniFile: object(expression: "HEAD:{$iniPath}") {
                  ... on Blob { text }
                }
              }
            }
            GRAPHQL;

        $response = $this->curlGraphQL($query);
        if (empty($response) || empty($response->data) || empty($response->data->repository)) {
            $this->graphqlCache[$addonUrl] = null;
            return null;
        }

        $result = $this->parseGraphQLRepo($response->data->repository, $name);

        $this->graphqlCache[$addonUrl] = $result;
        return $result;
    }

    /**
     * Parse a GraphQL repository object into an associative array.
     *
     * @param object $repo The repository object from GraphQL response.
     * @param string $projectName The project name (repo part of the URL).
     * @return array Associative array keyed by CSV header names.
     */
    protected function parseGraphQLRepo(object $repo, string $projectName): array
    {
        $result = [];

        // Dates.
        $result['Creation date'] = $repo->createdAt ?? '';
        // pushedAt = last code push; updatedAt = any repo event.
        $result['Last update'] = ($repo->isFork ?? false)
            ? ($repo->updatedAt ?? '')
            : ($repo->pushedAt ?? '');
        $result['Last activity'] = $repo->updatedAt ?? '';

        // Fork source: direct parent URL (empty if not a fork).
        $result['Fork source'] = ($repo->isFork ?? false) && !empty($repo->parent)
            ? $repo->parent->url
            : '';

        // Stats from repository.
        $result['Stars'] = $repo->stargazerCount ?? 0;
        $result['Forks'] = $repo->forkCount ?? 0;
        $result['Watchers'] = $repo->watchers->totalCount ?? 0;

        // Issues and PRs: GraphQL gives real counts, no overlap.
        $result['Open issues'] = $repo->openIssues->totalCount ?? 0;
        $result['Total issues'] = ($repo->openIssues->totalCount ?? 0)
            + ($repo->closedIssues->totalCount ?? 0);
        $result['Open PRs'] = $repo->openPRs->totalCount ?? 0;
        $result['Total PRs'] = ($repo->openPRs->totalCount ?? 0)
            + ($repo->closedPRs->totalCount ?? 0)
            + ($repo->mergedPRs->totalCount ?? 0);

        // Releases and tags counts.
        $result['Count versions'] = $repo->releases->totalCount ?? 0;
        $result['Count tags'] = $repo->tags->totalCount ?? 0;

        // Downloads and last released zip from release assets.
        $releases = $repo->releases->nodes ?? [];
        $namespace = $this->extractNamespaceFromProjectName($projectName);
        $totalDownloads = 0;
        $lastReleasedZip = '';
        foreach ($releases as $i => $release) {
            // GraphQL may return null nodes on partial errors.
            if (!$release) {
                continue;
            }
            $version = (string) ($release->tagName ?? '');
            $assets = array_values(array_filter($release->releaseAssets->nodes ?? []));
            foreach (self::filterReleaseZips($namespace, $version, $assets) as $asset) {
                $totalDownloads += (int) ($asset->downloadCount ?? 0);
                if ($i === 0 && empty($lastReleasedZip)) {
                    $lastReleasedZip = $asset->downloadUrl;
                }
            }
            // Fallback: use first asset of latest release if no name match.
            if ($i === 0 && empty($lastReleasedZip) && $assets) {
                $lastReleasedZip = (string) ($assets[0]->downloadUrl ?? '');
            }
        }
        $result['Total downloads'] = $totalDownloads;
        $result['Last released zip'] = $lastReleasedZip;

        // Directory name (namespace derived from project name).
        $result['Directory name'] = $namespace;

        // Ini file content (internal, not a CSV column).
        $result['_ini_content'] = $repo->iniFile->text ?? null;

        return $result;
    }

    /**
     * Fetch addon data for multiple GitHub repos using batched GraphQL.
     *
     * Groups URLs into batches of 10 and sends a single GraphQL query
     * per batch using aliases (repo0, repo1, …). Results are stored in
     * $this->graphqlCache so that subsequent fetchAddonGraphQL() calls
     * find the data already cached.
     *
     * @param array $addonUrls GitHub addon URLs.
     */
    protected function fetchAddonsGraphQLBatch(array $addonUrls): void
    {
        $token = $this->options['token']['api.github.com'] ?? '';
        if (empty($token)) {
            return;
        }

        $iniPath = str_replace(DIRECTORY_SEPARATOR, '/', $this->args['ini']);

        // Build list of repos to fetch (skip already cached).
        $repos = [];
        foreach ($addonUrls as $url) {
            if (array_key_exists($url, $this->graphqlCache)) {
                continue;
            }
            $server = strtolower(parse_url($url, PHP_URL_HOST));
            if ($server !== 'github.com') {
                continue;
            }
            $project = trim(parse_url($url, PHP_URL_PATH), '/');
            $parts = explode('/', $project, 2);
            $owner = $parts[0] ?? '';
            $name = $parts[1] ?? '';
            if (empty($owner) || empty($name)) {
                $this->graphqlCache[$url] = null;
                continue;
            }
            $repos[] = [
                'url' => $url,
                'owner' => $owner,
                'name' => $name,
            ];
        }

        if (empty($repos)) {
            return;
        }

        $batchSize = self::GRAPHQL_BATCH_SIZE;
        $chunks = array_chunk($repos, $batchSize);
        $totalFetched = 0;
        $totalRequests = 0;

        while ($chunks) {
            $chunk = array_shift($chunks);
            ++$totalRequests;
            // Build batched query with aliases.
            $fields = <<<'GRAPHQL'
                createdAt
                updatedAt
                pushedAt
                isFork
                isArchived
                parent { url }
                stargazerCount
                forkCount
                watchers { totalCount }
                openIssues: issues(states: OPEN) { totalCount }
                closedIssues: issues(states: CLOSED) { totalCount }
                openPRs: pullRequests(states: OPEN) { totalCount }
                closedPRs: pullRequests(states: CLOSED) { totalCount }
                mergedPRs: pullRequests(states: MERGED) { totalCount }
                releases(first: 100, orderBy: {field: CREATED_AT, direction: DESC}) {
                  totalCount
                  nodes {
                    tagName
                    releaseAssets(first: 50) {
                      nodes { name downloadCount downloadUrl }
                    }
                  }
                }
                tags: refs(refPrefix: "refs/tags/") { totalCount }
GRAPHQL;

            $parts = [];
            foreach ($chunk as $i => $repo) {
                $owner = addcslashes($repo['owner'], '"\\');
                $name = addcslashes($repo['name'], '"\\');
                $parts[] = <<<GRAPHQL
                  repo{$i}: repository(owner: "{$owner}", name: "{$name}") {
                    {$fields}
                    iniFile: object(expression: "HEAD:{$iniPath}") {
                      ... on Blob { text }
                    }
                  }
GRAPHQL;
            }

            $query = "{\n" . implode("\n", $parts) . "\n}";

            $response = $this->curlGraphQL($query, true);

            // When the query is too big, the data are truncated without other
            // notice (no release asset, so no download), so split the batch.
            $isTruncated = false;
            foreach ($response->errors ?? [] as $error) {
                if (($error->type ?? '') === 'RESOURCE_LIMITS_EXCEEDED') {
                    $isTruncated = true;
                    break;
                }
            }
            if ($isTruncated && count($chunk) > 1) {
                $half = (int) ceil(count($chunk) / 2);
                array_unshift($chunks, array_slice($chunk, 0, $half), array_slice($chunk, $half));
                $this->log(sprintf('[GraphQL] Batch of %d repos too big: split in two.', count($chunk)));
                continue;
            }
            if ($isTruncated) {
                // A single repo that is too big is fetched without batch.
                $this->graphqlCache[$chunk[0]['url']] = null;
                continue;
            }

            if (empty($response) || empty($response->data)) {
                // Mark all as null so individual calls don't retry.
                foreach ($chunk as $repo) {
                    $this->graphqlCache[$repo['url']] = null;
                }
                continue;
            }

            // Parse each alias result.
            foreach ($chunk as $i => $repo) {
                $alias = 'repo' . $i;
                $repoData = $response->data->$alias ?? null;
                if (empty($repoData)) {
                    $this->graphqlCache[$repo['url']] = null;
                    continue;
                }
                $result = $this->parseGraphQLRepo($repoData, $repo['name']);
                $this->graphqlCache[$repo['url']] = $result;
                $totalFetched++;
            }
        }

        if ($totalFetched > 0) {
            $this->log(sprintf(
                '[GraphQL] Batch prefetched %d repos in %d request(s).',
                $totalFetched,
                $totalRequests
            ));
        }
    }

    /**
     * Fetch multiple URLs in parallel using curl_multi.
     *
     * @param array $urls List of URLs to fetch.
     * @param int $batchSize Number of concurrent requests (default 10).
     * @return array Associative array of URL => response.
     */
    protected function curlMultiBatch(array $urls, int $batchSize = 10): array
    {
        static $cache = [];
        $results = [];
        $toFetch = [];

        // Check cache first
        foreach ($urls as $url) {
            if (isset($cache[$url])) {
                $results[$url] = $cache[$url];
            } else {
                $toFetch[] = $url;
            }
        }

        if (empty($toFetch)) {
            return $results;
        }

        // Process in batches
        $batches = array_chunk($toFetch, $batchSize);

        foreach ($batches as $batch) {
            $multiHandle = curl_multi_init();
            $handles = [];

            foreach ($batch as $url) {
                $ch = curl_init();
                $server = strtolower(parse_url($url, PHP_URL_HOST));

                $headers = [];
                if (strpos($server, 'github') !== false) {
                    $userAgent = 'Daniel-KM/UpgradeToOmekaS';
                    $headers[] = 'Accept: application/vnd.github+json';
                    $headers[] = 'X-GitHub-Api-Version: 2022-11-28';
                    if (!empty($this->options['token'][$server])) {
                        $headers[] = 'Authorization: token ' . $this->options['token'][$server];
                    }
                } else {
                    $userAgent = 'Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/135.0';
                }

                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                if ($headers) {
                    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                }

                curl_multi_add_handle($multiHandle, $ch);
                $handles[$url] = $ch;
            }

            // Execute all requests
            $running = null;
            do {
                curl_multi_exec($multiHandle, $running);
                curl_multi_select($multiHandle);
            } while ($running > 0);

            // Collect results
            foreach ($handles as $url => $ch) {
                $response = curl_multi_getcontent($ch);
                $output = json_decode($response);

                if (!empty($output) && (is_array($output) || is_object($output))) {
                    // Check for error messages
                    if (is_object($output) && !empty($output->message)) {
                        $cache[$url] = [];
                    } elseif (is_array($output) && !empty($output['message'])) {
                        $cache[$url] = [];
                    } else {
                        $cache[$url] = $output;
                    }
                } else {
                    $cache[$url] = [];
                }

                $results[$url] = $cache[$url];
                curl_multi_remove_handle($multiHandle, $ch);
                curl_close($ch);
            }

            curl_multi_close($multiHandle);
        }

        return $results;
    }

    /**
     * Prefetch API data for multiple addons in parallel.
     *
     * @param array $addonUrls List of addon URLs.
     */
    protected function prefetchAddonData(array $addonUrls): void
    {
        // Try GraphQL batch first (GitHub only, needs token).
        $githubUrls = [];
        $restUrls = [];
        foreach ($addonUrls as $addonUrl) {
            $server = strtolower(parse_url($addonUrl, PHP_URL_HOST));
            if ($server === 'github.com'
                && !empty($this->options['token']['api.github.com'])
            ) {
                $githubUrls[] = $addonUrl;
            } else {
                $restUrls[] = $addonUrl;
            }
        }

        if ($githubUrls) {
            $this->fetchAddonsGraphQLBatch($githubUrls);
        }

        // GitLab or GitHub without token: use REST prefetch.
        if ($restUrls) {
            $apiUrls = [];
            foreach ($restUrls as $addonUrl) {
                $server = strtolower(parse_url($addonUrl, PHP_URL_HOST));
                $project = trim(parse_url($addonUrl, PHP_URL_PATH), '/');
                switch ($server) {
                    case 'github.com':
                        $apiUrls[] = 'https://api.github.com/repos/' . $project;
                        break;
                    case 'gitlab.com':
                        $encodedProject = self::encodeGitLabPath($project);
                        $apiUrls[] = 'https://gitlab.com/api/v4/projects/'
                            . $encodedProject;
                        break;
                }
            }
            if ($apiUrls) {
                $this->curlMultiBatch($apiUrls, 10);
            }
        }

        // Prefetch mirror url checks in parallel.
        $this->prefetchMirrorUrls($addonUrls);
    }

    /**
     * Prefetch mirror URL existence checks in parallel.
     *
     * For GitHub addons, check if a GitLab mirror exists (and vice versa).
     * Results are stored in mirrorUrlsCache so that detectMirrorUrls()
     * finds them already resolved.
     *
     * @param array $addonUrls List of addon URLs to check.
     */
    protected function prefetchMirrorUrls(array $addonUrls): void
    {
        if (empty($this->options['cacheMirrorUrls'])) {
            return;
        }

        // Collect URLs that need mirror checking (not already cached).
        // Map: GitLab API URL => original addon URL.
        $gitlabChecks = [];
        $githubChecks = [];

        foreach ($addonUrls as $addonUrl) {
            if ($this->isMirrorUrlCached($addonUrl)) {
                continue;
            }

            $server = strtolower(parse_url($addonUrl, PHP_URL_HOST));
            $path = trim(parse_url($addonUrl, PHP_URL_PATH), '/');

            if ($server === 'github.com') {
                // Check if GitLab mirror exists.
                $encodedProject = self::encodeGitLabPath($path);
                $apiUrl = 'https://gitlab.com/api/v4/projects/'
                    . $encodedProject;
                $gitlabChecks[$apiUrl] = $addonUrl;
            } elseif ($server === 'gitlab.com') {
                // Check if GitHub mirror exists.
                $parts = explode('/', $path, 2);
                if (!empty($parts[0]) && !empty($parts[1])) {
                    $apiUrl = 'https://api.github.com/repos/' . $path;
                    $githubChecks[$apiUrl] = $addonUrl;
                }
            }
        }

        // Batch check GitLab mirrors for GitHub addons.
        if ($gitlabChecks) {
            $responses = $this->curlMultiBatch(
                array_keys($gitlabChecks),
                10
            );
            foreach ($gitlabChecks as $apiUrl => $addonUrl) {
                $response = $responses[$apiUrl] ?? null;
                if (!empty($response) && is_object($response)
                    && !empty($response->id)
                ) {
                    $path = trim(parse_url($addonUrl, PHP_URL_PATH), '/');
                    $this->addMirrorUrl($addonUrl, 'https://gitlab.com/' . $path);
                } else {
                    $this->addMirrorUrl($addonUrl, '');
                }
            }
        }

        // Batch check GitHub mirrors for GitLab addons.
        if ($githubChecks) {
            $responses = $this->curlMultiBatch(
                array_keys($githubChecks),
                10
            );
            foreach ($githubChecks as $apiUrl => $addonUrl) {
                $response = $responses[$apiUrl] ?? null;
                if (!empty($response) && is_object($response)
                    && !empty($response->html_url)
                ) {
                    $path = trim(parse_url($addonUrl, PHP_URL_PATH), '/');
                    $this->addMirrorUrl($addonUrl, 'https://github.com/' . $path);
                } else {
                    $this->addMirrorUrl($addonUrl, '');
                }
            }
        }
    }

    /**
     * Fetch and parse the omeka_version_constraint from an ini raw URL.
     */
    protected function fetchConstraintFromIni(string $url): string
    {
        $ini = $this->fetchRawFile($url);
        if (empty($ini) || preg_match('/^\s*</', $ini)) {
            return '';
        }
        $parsed = @parse_ini_string($ini, true, INI_SCANNER_RAW);
        if (!is_array($parsed)) {
            return '';
        }
        $info = $parsed['info'] ?? $parsed;
        foreach (['omeka_version_constraint', 'omeka_minimum_version', 'omeka_target_version'] as $k) {
            if (!empty($info[$k])) {
                return trim((string) $info[$k], " \t\"'");
            }
        }
        return '';
    }

    /**
     * Fetch full release history (normalized) for a repository URL.
     *
     * @return array<string, array> Indexed by version with keys:
     *   download_url, tag_name, version, created, downloads.
     */
    protected function fetchAllReleases(string $addonUrl): array
    {
        $parts = parse_url($addonUrl);
        if (empty($parts['host']) || empty($parts['path'])) {
            return [];
        }
        $host = strtolower($parts['host']);
        $path = trim($parts['path'], '/');
        $segments = explode('/', $path);
        if (count($segments) < 2) {
            return [];
        }
        [$user, $project] = $segments;
        $project = preg_replace('~\.git$~', '', $project);

        $out = [];
        $iniPath = str_replace(DIRECTORY_SEPARATOR, '/', $this->args['ini'] ?? '');

        if ($host === 'github.com' || $host === 'www.github.com') {
            $base = 'https://api.github.com/repos/' . $user . '/' . $project . '/releases?per_page=100';
            $releases = $this->fetchAllGitHubPages($base);
            if (empty($releases)) {
                $tagsUrl = 'https://api.github.com/repos/' . $user . '/' . $project . '/tags?per_page=100';
                foreach ($this->fetchAllGitHubPages($tagsUrl) as $t) {
                    $tag = $t->name ?? '';
                    if ($tag === '') {
                        continue;
                    }
                    $version = ltrim($tag, 'vV');
                    $dl = sprintf('https://github.com/%s/%s/archive/refs/tags/%s.zip', $user, $project, $tag);
                    $rawBase = sprintf('https://raw.githubusercontent.com/%s/%s/%s/', $user, $project, $tag);
                    $out[$version] = [
                        'created' => '',
                        'download_url' => $dl,
                        'downloads' => 0,
                        'omeka_version_constraint' => $iniPath !== '' ? $this->fetchConstraintFromIni($rawBase . $iniPath) : '',
                        'tag_name' => $tag,
                        'version' => $version,
                    ];
                }
                return $out;
            }
            foreach ($releases as $r) {
                $tag = $r->tag_name ?? '';
                if ($tag === '') {
                    continue;
                }
                $version = ltrim($tag, 'vV');
                $dl = '';
                $downloads = 0;
                if (!empty($r->assets)) {
                    foreach ($r->assets as $a) {
                        $downloads += (int) ($a->download_count ?? 0);
                        if ($dl === '' && !empty($a->browser_download_url) && substr($a->name ?? '', -4) === '.zip') {
                            $dl = $a->browser_download_url;
                        }
                    }
                }
                if ($dl === '') {
                    $dl = sprintf('https://github.com/%s/%s/archive/refs/tags/%s.zip', $user, $project, $tag);
                }
                $rawBase = sprintf('https://raw.githubusercontent.com/%s/%s/%s/', $user, $project, $tag);
                $out[$version] = [
                    'created' => $r->created_at ?? '',
                    'download_url' => $dl,
                    'downloads' => $downloads,
                    'omeka_version_constraint' => $iniPath !== '' ? $this->fetchConstraintFromIni($rawBase . $iniPath) : '',
                    'tag_name' => $tag,
                    'version' => $version,
                ];
            }
        } elseif ($host === 'gitlab.com') {
            $encoded = self::encodeGitLabPath($path);
            $base = 'https://gitlab.com/api/v4/projects/' . $encoded . '/releases?per_page=100';
            $releases = $this->fetchAllGitLabPages($base);
            if (empty($releases)) {
                $tagsUrl = 'https://gitlab.com/api/v4/projects/' . $encoded . '/repository/tags?per_page=100';
                foreach ($this->fetchAllGitLabPages($tagsUrl) as $t) {
                    $tag = $t->name ?? '';
                    if ($tag === '') {
                        continue;
                    }
                    $version = ltrim($tag, 'vV');
                    $dl = sprintf('https://gitlab.com/%s/-/archive/%s/%s-%s.zip', $path, $tag, $project, $tag);
                    $rawBase = sprintf('https://gitlab.com/%s/-/raw/%s/', $path, $tag);
                    $out[$version] = [
                        'created' => $t->commit->created_at ?? '',
                        'download_url' => $dl,
                        'downloads' => 0,
                        'omeka_version_constraint' => $iniPath !== '' ? $this->fetchConstraintFromIni($rawBase . $iniPath) : '',
                        'tag_name' => $tag,
                        'version' => $version,
                    ];
                }
                return $out;
            }
            foreach ($releases as $r) {
                $tag = $r->tag_name ?? '';
                if ($tag === '') {
                    continue;
                }
                $version = ltrim($tag, 'vV');
                $dl = '';
                // Prefer release asset links: gulp uploads a full package zip
                // (with vendor/) as a generic package. The "sources" are the
                // git archive (tracked files only, vendor/ is gitignored).
                if (!empty($r->assets) && !empty($r->assets->links)) {
                    foreach ($r->assets->links as $l) {
                        if (substr($l->name ?? '', -4) === '.zip' || substr($l->url ?? '', -4) === '.zip') {
                            $dl = $l->url;
                            break;
                        }
                    }
                }
                if ($dl === '' && !empty($r->assets) && !empty($r->assets->sources)) {
                    foreach ($r->assets->sources as $s) {
                        if (($s->format ?? '') === 'zip') {
                            $dl = $s->url;
                            break;
                        }
                    }
                }
                if ($dl === '') {
                    $dl = sprintf('https://gitlab.com/%s/-/archive/%s/%s-%s.zip', $path, $tag, $project, $tag);
                }
                $rawBase = sprintf('https://gitlab.com/%s/-/raw/%s/', $path, $tag);
                $out[$version] = [
                    'created' => $r->created_at ?? ($r->released_at ?? ''),
                    'download_url' => $dl,
                    'downloads' => 0,
                    'omeka_version_constraint' => $iniPath !== '' ? $this->fetchConstraintFromIni($rawBase . $iniPath) : '',
                    'tag_name' => $tag,
                    'version' => $version,
                ];
            }
        }
        return $out;
    }

    /**
     * Fetch all pages from a paginated GitHub API endpoint.
     *
     * @param string $baseUrl The base URL with per_page parameter.
     * @param int $maxPages Maximum pages to fetch (safety limit).
     * @return array All items from all pages.
     */
    protected function fetchAllGitHubPages(string $baseUrl, int $maxPages = 10): array
    {
        $allItems = [];
        $page = 1;

        while ($page <= $maxPages) {
            // Use base URL as-is for page 1 to benefit from curl cache
            // when the same URL was already fetched (e.g. last released zip).
            $url = $page === 1 ? $baseUrl : $baseUrl . '&page=' . $page;
            $content = $this->curl($url, [], false);

            if (empty($content) || !is_array($content)) {
                break;
            }

            $allItems = array_merge($allItems, $content);

            // If we got less than 100 items, we've reached the last page.
            if (count($content) < 100) {
                break;
            }

            $page++;
        }

        return $allItems;
    }

    /**
     * Fetch all pages from a paginated GitLab API endpoint.
     *
     * @param string $baseUrl The base URL with per_page parameter.
     * @param int $maxPages Maximum pages to fetch (safety limit).
     * @return array All items from all pages.
     */
    protected function fetchAllGitLabPages(string $baseUrl, int $maxPages = 10): array
    {
        $allItems = [];
        $page = 1;

        while ($page <= $maxPages) {
            // Use base URL as-is for page 1 to benefit from curl cache
            // when the same URL was already fetched (e.g. last released zip).
            $url = $page === 1 ? $baseUrl : $baseUrl . '&page=' . $page;
            $content = $this->curl($url, [], false);

            if (empty($content) || !is_array($content)) {
                break;
            }

            $allItems = array_merge($allItems, $content);

            // GitLab default per_page is 20, max is 100.
            // If we got less than 100 items, we've reached the last page.
            if (count($content) < 100) {
                break;
            }

            $page++;
        }

        return $allItems;
    }

    /**
     * Fetch a raw file from a URL with caching and retry logic.
     *
     * @param string $url The URL to fetch
     * @param int $maxRetries Maximum retry attempts for network errors.
     * @return string|false The file content or false on failure
     */
    protected function fetchRawFile($url, $maxRetries = 3)
    {
        static $cache = [];

        if (isset($cache[$url])) {
            [$content, $this->lastRawHttpCode] = $cache[$url];
            return $content;
        }

        if ($this->isRateLimited($url)) {
            $this->lastRawHttpCode = 429;
            return false;
        }

        // The token is sent to the GitLab api only, without redirect.
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $httpHeaders = [];
        $isGitLabApi = $host === 'gitlab.com' && strpos((string) parse_url($url, PHP_URL_PATH), '/api/') === 0;
        if ($isGitLabApi && !empty($this->options['token']['gitlab.com'])) {
            $httpHeaders[] = 'PRIVATE-TOKEN: ' . $this->options['token']['gitlab.com'];
        }

        $content = false;
        $attempt = 0;

        while ($attempt < $maxRetries) {
            $attempt++;

            // Use stream context for better control.
            $context = stream_context_create([
                'http' => [
                    'timeout' => 30,
                    'ignore_errors' => true,
                    'user_agent' => 'Daniel-KM/UpgradeToOmekaS',
                    'header' => $httpHeaders,
                    'follow_location' => $httpHeaders ? 0 : 1,
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                ],
            ]);

            $content = @file_get_contents($url, false, $context);

            // Check the last HTTP response code, after redirects.
            $httpCode = 0;
            if (isset($http_response_header) && is_array($http_response_header)) {
                foreach ($http_response_header as $header) {
                    if (preg_match('/^HTTP\/[\d.]+\s+(\d+)/', $header, $matches)) {
                        $httpCode = (int) $matches[1];
                    }
                }
            }
            $this->lastRawHttpCode = $httpCode;

            // 404 (file doesn't exist) - discard error page body, don't retry.
            if ($httpCode === 404) {
                $content = false;
                break;
            }
            // Success - don't retry.
            if ($content !== false && $httpCode >= 200 && $httpCode < 300) {
                break;
            }
            // Error page (rate limit, server error), not the file.
            $content = false;

            // Rate limit: pause as requested by the server, if not too long.
            $retryAfter = in_array($httpCode, [403, 429], true) ? self::retryAfter($http_response_header ?? []) : null;
            if ($retryAfter !== null) {
                if ($retryAfter > self::MAX_RETRY_AFTER || $attempt >= $maxRetries) {
                    $this->setRateLimited($url, $retryAfter, $httpCode);
                    break;
                }
                $this->log(sprintf('[Rate limit   ] %s (HTTP %d): pause %ds.', $url, $httpCode, $retryAfter));
                sleep($retryAfter);
                continue;
            }

            // Network error or server error - retry with backoff.
            if ($attempt < $maxRetries) {
                $sleepTime = pow(2, $attempt);
                if ($this->options['debug']) {
                    $this->log(sprintf(
                        '[fetchRawFile] Attempt %d/%d failed for %s (HTTP %d). Retrying in %ds...',
                        $attempt,
                        $maxRetries,
                        $url,
                        $httpCode,
                        $sleepTime
                    ));
                }
                sleep($sleepTime);
            }
        }

        // Cache successful and missing files only: other errors are temporary.
        if ($content !== false || $this->lastRawHttpCode === 404) {
            $cache[$url] = [$content, $this->lastRawHttpCode];
        }

        return $content;
    }

    protected function getIniForAddon($addonUrl, $iniPath = null)
    {
        static $addons = [];
        static $addonTypes = [];

        // The ini path is used in some non-standard repositories.
        $keyAddon = $addonUrl . ($iniPath ? ' iniPath' : '');

        // The check on the addon type avoids to return a wrong ini.
        if (isset($addons[$keyAddon])
            && $addonTypes[$keyAddon] === $this->type
        ) {
            return $addons[$keyAddon];
        }

        // If the URL was already identified as a different addon type, skip:
        // a module won't have a theme.ini and vice versa.
        if (isset($addonTypes[$keyAddon]) && $addonTypes[$keyAddon] !== $this->type) {
            return '';
        }

        // Check if URL is in the invalid cache for this type (skip fetching).
        // Only check cache when no custom iniPath is provided.
        if (empty($iniPath) && $this->isUrlInvalidCached($addonUrl)) {
            if ($this->options['debug']) {
                $this->log('[Cached invalid]' . ' ' . $addonUrl);
            }
            return '';
        }

        $server = strtolower(parse_url($addonUrl, PHP_URL_HOST));
        switch ($server) {
            case 'github.com':
                $addonIniBase = str_ireplace('github.com', 'raw.githubusercontent.com', $addonUrl);
                if ($iniPath) {
                    $replacements = [
                        '/tree/main/' => '/main/',
                        '/tree/master/' => '/master/',
                        '/tree/develop/' => '/develop/',
                    ];
                    $addonIniBase = str_replace(
                        array_keys($replacements),
                        array_values($replacements),
                        $addonIniBase
                    );
                }
                break;
            case 'gitlab.com':
                // GitLab raw file URL format: /project/-/raw/branch/path
                $addonIniBase = $addonUrl . '/-/raw';
                break;
            default:
                $addonIniBase = $addonUrl;
                break;
        }

        // On GitLab, the api uses the token, so the limit is not the one of the
        // anonymous traffic per ip.
        $buildIniUrl = function (string $branch) use ($server, $addonUrl, $addonIniBase, $iniPath): string {
            if ($server === 'gitlab.com' && !$iniPath) {
                return 'https://gitlab.com/api/v4/projects/'
                    . self::encodeGitLabPath(trim((string) parse_url($addonUrl, PHP_URL_PATH), '/'))
                    . '/repository/files/' . rawurlencode(str_replace(DIRECTORY_SEPARATOR, '/', $this->args['ini']))
                    . '/raw?ref=' . $branch;
            }
            return $addonIniBase . '/' . ($iniPath ?: ($branch . '/' . $this->args['ini']));
        };

        $addonIni = $buildIniUrl('master');
        $ini = $this->fetchRawFile($addonIni);
        if (empty($ini)) {
            $httpCodeMaster = $this->lastRawHttpCode;
            $addonIni = $buildIniUrl('main');
            $ini = $this->fetchRawFile($addonIni);
            if (empty($ini)) {
                if ($this->lastRawHttpCode !== 404 || $httpCodeMaster !== 404) {
                    $this->log(sprintf('[Unavailable   ] %s (HTTP %d)', $addonUrl, $this->lastRawHttpCode));
                    return '';
                }
                $this->log('[No config ini ]' . ' ' . $addonUrl);
                if ($this->options['debug']) {
                    $this->log(' Addon ini: ' . $addonIni);
                }
                // Add to invalid URLs cache for this type.
                $this->addInvalidUrl($addonUrl);
                return '';
            }
        }

        // Reject HTML pages (Cloudflare challenges, error pages, etc.).
        if (preg_match('/^\s*</', $ini)) {
            $this->log('[No config ini ]' . ' ' . $addonUrl);
            $this->addInvalidUrl($addonUrl);
            return '';
        }

        $addons[$keyAddon] = $ini;
        $addonTypes[$keyAddon] = $this->type;

        return $ini;
    }

    /**
     * Check if the host of a url is rate limited for a long time.
     */
    protected function isRateLimited(string $url): bool
    {
        return ($this->rateLimitedUntil[self::rateLimitScope($url)] ?? 0) > time();
    }

    /**
     * Skip all next requests to the host of a url until the end of the delay.
     */
    protected function setRateLimited(string $url, int $delay, int $httpCode): void
    {
        $scope = self::rateLimitScope($url);
        $this->rateLimitedUntil[$scope] = time() + $delay;
        $this->log(sprintf(
            '[Rate limit   ] %s (HTTP %d): requests to %s skipped until %s.',
            $url, $httpCode, $scope, date('H:i:s', $this->rateLimitedUntil[$scope])
        ));
    }

    /**
     * Get the scope of a rate limit: the api and the site of a host have
     * different limits (authenticated or not).
     */
    public static function rateLimitScope(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $isApi = strpos((string) parse_url($url, PHP_URL_PATH), '/api/') === 0;
        return $host . ($isApi ? '/api' : '');
    }

    /**
     * Count the commits of a fork that are not in its source repository.
     *
     * The comparison is done on GitHub, with the repository or its mirror, or
     * on GitLab for a fork declared on GitLab. Return null when unknown.
     */
    protected function countForkCommits(string $addonUrl, string $forkSource, string $alternateUrls): ?int
    {
        $path = fn (string $u): string => trim((string) parse_url($u, PHP_URL_PATH), '/');
        $host = fn (string $u): string => strtolower((string) parse_url($u, PHP_URL_HOST));

        $urls = [$addonUrl];
        foreach (array_filter(array_map('trim', explode(',', $alternateUrls))) as $url) {
            if (self::isMirrorUrl($addonUrl, $url)) {
                $urls[] = $url;
            }
        }

        foreach ($urls as $url) {
            if ($host($url) !== $host($forkSource)) {
                continue;
            }
            if ($host($url) === 'github.com') {
                [$owner, $repo] = explode('/', $path($url)) + [1 => ''];
                $response = $this->curl('https://api.github.com/repos/' . $path($forkSource)
                    . '/compare/HEAD...' . $owner . ':' . $repo . ':HEAD?per_page=1', [], false);
                if (isset($response->ahead_by)) {
                    return (int) $response->ahead_by;
                }
            } elseif ($host($url) === 'gitlab.com') {
                $api = 'https://gitlab.com/api/v4/projects/';
                $fork = $this->curl($api . self::encodeGitLabPath($path($url)), [], false);
                $source = $this->curl($api . self::encodeGitLabPath($path($forkSource)), [], false);
                if (empty($fork->id) || empty($source->id) || empty($fork->default_branch) || empty($source->default_branch)) {
                    continue;
                }
                $response = $this->curl($api . $fork->id . '/repository/compare?from=' . rawurlencode($source->default_branch)
                    . '&to=' . rawurlencode($fork->default_branch) . '&from_project_id=' . $source->id, [], false);
                if (isset($response->commits) && is_array($response->commits)) {
                    return count($response->commits);
                }
            }
        }

        return null;
    }

    /**
     * Get the zip files of the addon in the assets of a release.
     *
     * Some addons, like Mirador, include some dependencies zipped in some
     * releases, and some other ones, like Log, have files for some versions
     * of php. So the files are filtered with the name of the addon, an
     * optional version (with or without "v") and an optional php suffix. When
     * no file matches, the single zip of the release is used.
     *
     * @param array $assets Objects with a property "name".
     */
    public static function filterReleaseZips(string $namespace, string $tag, array $assets): array
    {
        $versions = array_unique(array_filter([$tag, ltrim($tag, 'vV')]));
        $version = $versions ? '(?:' . implode('|', array_map(fn ($v) => preg_quote($v, '~'), $versions)) . ')?' : '';
        $regex = '~' . preg_quote($namespace, '~') . '[ ._-]?' . $version . '(?:[ ._-]?php[\d ._-]*)?\.zip$~i';
        $zips = array_values(array_filter($assets, fn ($asset) => substr(strtolower((string) ($asset->name ?? '')), -4) === '.zip'));
        $matches = array_values(array_filter($zips, fn ($asset) => (bool) preg_match($regex, (string) $asset->name)));
        return $matches ?: (count($zips) === 1 ? $zips : []);
    }

    /**
     * Check if a url is a mirror of a repository: same owner on another host.
     */
    public static function isMirrorUrl(string $url, string $mirrorUrl): bool
    {
        $owner = fn (string $u): string => strtolower(explode('/', trim((string) parse_url($u, PHP_URL_PATH), '/'))[0]);
        $host = fn (string $u): string => strtolower((string) parse_url($u, PHP_URL_HOST));
        return $host($url) !== $host($mirrorUrl)
            && $owner($url) !== ''
            && $owner($url) === $owner($mirrorUrl);
    }

    /**
     * Get the delay in seconds requested by a server to retry, if any.
     *
     * Manage the standard header Retry-After (seconds or http date) and the
     * rate limit headers of GitHub and GitLab when the limit is reached.
     *
     * @param string[] $headerLines Raw http header lines.
     */
    public static function retryAfter(array $headerLines): ?int
    {
        $headers = [];
        foreach ($headerLines as $line) {
            $pos = strpos($line, ':');
            if ($pos) {
                $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }

        $value = $headers['retry-after'] ?? null;
        if ($value !== null && $value !== '') {
            $delay = ctype_digit($value) ? (int) $value : (int) strtotime($value) - time();
            return max(1, $delay);
        }

        $remaining = $headers['x-ratelimit-remaining'] ?? $headers['ratelimit-remaining'] ?? null;
        $reset = $headers['x-ratelimit-reset'] ?? $headers['ratelimit-reset'] ?? null;
        if ($remaining === '0' && $reset !== null && ctype_digit($reset)) {
            return max(1, (int) $reset - time());
        }

        return null;
    }

    /**
     * Get a stable delay per url to spread the expiration of cached entries.
     *
     * Entries checked during the same run would expire on the same day and
     * would be re-checked all together, making some runs much longer.
     */
    protected static function cacheJitter(string $url, int $maxDays): int
    {
        return (crc32($url) % ($maxDays + 1)) * 86400;
    }

    /**
     * Check if a download url is the one of the specified version.
     *
     * The last released zip may be older than the version of the ini file, or
     * may be a source archive of another tag.
     */
    public static function isUrlForVersion(string $url, string $version): bool
    {
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        return $version !== ''
            && (bool) preg_match('~(?<![\d.])' . preg_quote(ltrim($version, 'vV'), '~') . '(?!\.?\d)~', $path);
    }

    /**
     * Get the archive url of the default branch of a GitHub or GitLab repo.
     */
    public static function defaultBranchArchiveUrl(string $url, string $repo): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $url = rtrim($url, '/');
        if ($repo === '') {
            return '';
        } elseif ($host === 'github.com') {
            return $url . '/archive/HEAD.zip';
        } elseif ($host === 'gitlab.com') {
            return $url . '/-/archive/HEAD/' . $repo . '-HEAD.zip';
        }
        return '';
    }

    /**
     * Encode a GitLab namespace or project path for the api.
     *
     * The dot is encoded too: else GitLab takes the part after it as a format
     * extension (for example "matthewd.xyzAI/Foo") and answers a wrong project.
     */
    public static function encodeGitLabPath(string $path): string
    {
        return str_replace('.', '%2E', rawurlencode($path));
    }

    /**
     * Read a csv file into rows, handling quoted multi-line fields. A
     * line-based str_getcsv (array_map('str_getcsv', file(...))) splits fields
     * containing newlines, corrupting records such as multi-line descriptions.
     *
     * @param string $path
     * @return array
     */
    public static function readCsvRows(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return $rows;
        }
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);
        return $rows;
    }

    /**
     * Save an array into a csv file.
     *
     * @param string $destination
     * @param array $array
     * @return bool
     */
    protected function saveToCsvFile($destination, array $array)
    {
        $handle = fopen($destination, 'w');
        if (empty($handle)) {
            return false;
        }
        foreach ($array as $row) {
            // Ensure numeric keys are in order: PHP arrays maintain
            // insertion order, and new keys created out of sequence
            // (e.g. key 28 before 26) would produce swapped CSV columns.
            ksort($row);
            fputcsv($handle, $row, ',', '"', '');
        }
        return fclose($handle);
    }

    /**
     * Save an array into a tsv file.
     *
     * @param string $destination
     * @param array $array
     * @return bool
     */
    protected function saveToTsvFile($destination, array $array)
    {
        $handle = fopen($destination, 'w');
        if (empty($handle)) {
            return false;
        }
        foreach ($array as $row) {
            fputcsv($handle, $row, "\t", "\0", '');
        }
        return fclose($handle);
    }

    /**
     * Save an array into a json file.
     *
     * @param string $destination
     * @param array $array
     * @return bool
     */
    protected function saveToJsonFile($destination, array $array)
    {
        $json = json_encode($array, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return (bool) file_put_contents($destination, $json);
    }

    /**
     * Echo a message to the standard output.
     *
     * @param mixed $message
     */
    protected function log($message): void
    {
        if (is_array($message)) {
            print_r($message);
        } else {
            echo $message . PHP_EOL;
        }
    }

    /**
     * Start a new processing step with progress tracking.
     *
     * @param string $stepName Name of the step
     * @param int $total Total items to process (0 if unknown)
     */
    protected function startStep(string $stepName, int $total = 0): void
    {
        $this->currentStep = $stepName;
        $this->stepStartTime = microtime(true);
        $this->progressCurrent = 0;
        $this->progressTotal = $total;
        $this->lastProgressOutput = 0;

        if ($total > 0) {
            $this->log(sprintf('[%s] Starting: %d items to process...', $stepName, $total));
        } else {
            $this->log(sprintf('[%s] Starting...', $stepName));
        }
    }

    /**
     * Update progress for current step.
     *
     * @param int $current Current item number
     * @param string $itemName Optional name of current item
     * @param bool $force Force output even if not at interval
     */
    protected function updateProgress(int $current, string $itemName = '', bool $force = false): void
    {
        $this->progressCurrent = $current;

        // Only output every 10 items or when forced, to avoid too much output
        $outputInterval = max(1, (int)($this->progressTotal / 20)); // ~5% intervals
        if (!$force && $current !== $this->progressTotal && ($current - $this->lastProgressOutput) < $outputInterval) {
            return;
        }
        $this->lastProgressOutput = $current;

        $elapsed = microtime(true) - $this->stepStartTime;

        if ($this->progressTotal > 0) {
            $percent = round(($current / $this->progressTotal) * 100);
            $eta = $current > 0 ? ($elapsed / $current) * ($this->progressTotal - $current) : 0;

            if ($itemName) {
                $this->log(sprintf(
                    '[%s] %d/%d (%d%%) - %s [step: %.1fs elapsed, ~%.1fs remaining]',
                    $this->currentStep,
                    $current,
                    $this->progressTotal,
                    $percent,
                    $itemName,
                    $elapsed,
                    $eta
                ));
            } else {
                $this->log(sprintf(
                    '[%s] %d/%d (%d%%) [step: %.1fs elapsed, ~%.1fs remaining]',
                    $this->currentStep,
                    $current,
                    $this->progressTotal,
                    $percent,
                    $elapsed,
                    $eta
                ));
            }
        } else {
            if ($itemName) {
                $this->log(sprintf('[%s] %d processed - %s [%.1fs]', $this->currentStep, $current, $itemName, $elapsed));
            } else {
                $this->log(sprintf('[%s] %d processed [%.1fs]', $this->currentStep, $current, $elapsed));
            }
        }
    }

    /**
     * Complete current step.
     *
     * @param string $summary Optional summary message
     */
    protected function endStep(string $summary = ''): void
    {
        $elapsed = microtime(true) - $this->stepStartTime;

        if ($summary) {
            $this->log(sprintf('[%s] Completed: %s [%.1fs]', $this->currentStep, $summary, $elapsed));
        } else {
            $this->log(sprintf('[%s] Completed [%.1fs]', $this->currentStep, $elapsed));
        }
        $this->log(''); // Empty line for readability
    }

    /**
     * Format elapsed time as human readable string.
     *
     * @param float $seconds
     * @return string
     */
    protected function formatTime(float $seconds): string
    {
        $secs = (int) $seconds;
        if ($secs < 60) {
            return sprintf('%.1fs', $seconds);
        } elseif ($secs < 3600) {
            return sprintf('%dm %ds', (int)($secs / 60), $secs % 60);
        } else {
            return sprintf('%dh %dm', (int)($secs / 3600), (int)(($secs % 3600) / 60));
        }
    }

    /**
     * Load the cache of invalid URLs for this addon type.
     *
     * Invalid URLs are URLs that don't have a valid ini file for this type.
     * A URL may be invalid for "module" but valid for "theme", so each type
     * has its own cache file.
     *
     * Each line is stored as "URL\tfirst_date\tlast_check_date". Expiration
     * depends on how long the URL has been known as invalid:
     * - Less than 3 months: re-check every month.
     * - 3 months or more: re-check once a year.
     * Lines without dates (old format) or with a single date are treated as
     * expired so the URL is re-checked.
     */
    protected function loadInvalidUrlsCache(): void
    {
        if (empty($this->options['cacheInvalidUrls'])) {
            return;
        }

        $cacheFile = $this->getInvalidUrlsCacheFile();
        if (!file_exists($cacheFile)) {
            $this->invalidUrlsCache = [];
            return;
        }

        $content = file_get_contents($cacheFile);
        if (empty($content)) {
            $this->invalidUrlsCache = [];
            return;
        }

        $lines = array_filter(array_map('trim', explode("\n", $content)));
        $oneMonthAgo = strtotime('-1 month');
        $threeMonthsAgo = strtotime('-3 months');
        $oneYearAgo = strtotime('-1 year');
        $this->invalidUrlsCache = [];
        $this->expiredFirstDates = [];
        $expired = 0;

        foreach ($lines as $line) {
            $parts = explode("\t", $line, 3);
            $url = $parts[0];
            $firstDate = $parts[1] ?? null;
            $lastCheck = $parts[2] ?? null;

            // Skip entries with missing dates (old format): force re-check.
            if (empty($firstDate) || empty($lastCheck)) {
                ++$expired;
                if (!empty($firstDate)) {
                    $this->expiredFirstDates[$url] = $firstDate;
                }
                continue;
            }

            $firstTs = strtotime($firstDate);
            $lastTs = strtotime($lastCheck);

            // Determine re-check interval based on age.
            if ($firstTs >= $threeMonthsAgo) {
                // Known invalid for less than 3 months: re-check monthly.
                $isExpired = $lastTs < $oneMonthAgo - self::cacheJitter($url, 10);
            } else {
                // Known invalid for 3 months or more: re-check yearly.
                $isExpired = $lastTs < $oneYearAgo - self::cacheJitter($url, 30);
            }

            if ($isExpired) {
                ++$expired;
                $this->expiredFirstDates[$url] = $firstDate;
                continue;
            }

            $this->invalidUrlsCache[$url] = ['first' => $firstDate, 'last' => $lastCheck];
        }

        // Rewrite the cache file if expired entries were removed.
        if ($expired) {
            $this->rewriteInvalidUrlsCache();
            $this->log(sprintf('[Cache] Expired %d invalid URLs for type "%s"', $expired, $this->type));
        }

        if ($this->options['debug']) {
            $this->log(sprintf('[Cache] Loaded %d invalid URLs for type "%s"', count($this->invalidUrlsCache), $this->type));
        }
    }

    /**
     * Save new invalid URLs to the cache file.
     *
     * Called at the end of processing to persist newly discovered invalid URLs.
     */
    protected function saveInvalidUrlsCache(): void
    {
        if (empty($this->options['cacheInvalidUrls'])) {
            return;
        }

        if (empty($this->newInvalidUrls)) {
            return;
        }

        $cacheFile = $this->getInvalidUrlsCacheFile();
        $cacheDir = dirname($cacheFile);

        // Create cache directory if it doesn't exist.
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }

        // Append new invalid URLs with first date and last check date.
        $today = date('Y-m-d');
        $lines = '';
        foreach ($this->newInvalidUrls as $url) {
            $firstDate = $this->expiredFirstDates[$url] ?? $today;
            $lines .= $url . "\t" . $firstDate . "\t" . $today . "\n";
        }
        file_put_contents($cacheFile, $lines, FILE_APPEND | LOCK_EX);

        $this->log(sprintf('[Cache] Saved %d new invalid URLs for type "%s"', count($this->newInvalidUrls), $this->type));
    }

    /**
     * Get the cache file path for invalid URLs of this type.
     *
     * @return string
     */
    protected function getInvalidUrlsCacheFile(): string
    {
        $cachePath = rtrim($this->options['cacheInvalidUrlsPath'] ?? '', '/\\');
        return $cachePath . DIRECTORY_SEPARATOR . 'invalid_urls_' . $this->type . '.txt';
    }

    /**
     * Check if a URL is in the invalid URLs cache for this type.
     *
     * @param string $url
     * @return bool
     */
    protected function isUrlInvalidCached(string $url): bool
    {
        if (empty($this->options['cacheInvalidUrls'])) {
            return false;
        }

        return isset($this->invalidUrlsCache[$url]);
    }

    /**
     * Check if a URL belongs to another addon type (plugin, module, theme, template).
     *
     * This avoids fetching ini files for URLs already known to be of a different type.
     *
     * @param string $url
     * @return bool
     */
    protected function isUrlInOtherType(string $url): bool
    {
        return isset($this->options['otherTypesUrls'][$url]);
    }

    /**
     * Add a URL to the invalid URLs cache for this type.
     *
     * @param string $url
     */
    protected function addInvalidUrl(string $url): void
    {
        if (empty($this->options['cacheInvalidUrls'])) {
            return;
        }

        // Don't add if already in cache.
        if (isset($this->invalidUrlsCache[$url])) {
            return;
        }

        $today = date('Y-m-d');
        $firstDate = $this->expiredFirstDates[$url] ?? $today;
        $this->invalidUrlsCache[$url] = ['first' => $firstDate, 'last' => $today];
        $this->newInvalidUrls[] = $url;
    }

    /**
     * Rewrite the cache file with current in-memory entries (after expiry).
     */
    protected function rewriteInvalidUrlsCache(): void
    {
        $cacheFile = $this->getInvalidUrlsCacheFile();
        $cacheDir = dirname($cacheFile);

        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }

        $lines = '';
        foreach ($this->invalidUrlsCache as $url => $dates) {
            $lines .= $url . "\t" . $dates['first'] . "\t" . $dates['last'] . "\n";
        }
        file_put_contents($cacheFile, $lines, LOCK_EX);
    }

    /**
     * Load cached mirror url lookups for this type.
     *
     * Format: url\tmirror_url_or_none\tdate
     * Entries are re-checked every 3 months (mirrors don't change often).
     */
    protected function loadMirrorUrlsCache(): void
    {
        if (empty($this->options['cacheMirrorUrls'])) {
            return;
        }

        $cacheFile = $this->getMirrorUrlsCacheFile();
        if (!file_exists($cacheFile)) {
            $this->mirrorUrlsCache = [];
            return;
        }

        $content = file_get_contents($cacheFile);
        if (empty($content)) {
            $this->mirrorUrlsCache = [];
            return;
        }

        $lines = array_filter(array_map('trim', explode("\n", $content)));
        $threeMonthsAgo = strtotime('-3 months');
        $this->mirrorUrlsCache = [];
        $expired = 0;

        foreach ($lines as $line) {
            $parts = explode("\t", $line, 3);
            $url = $parts[0] ?? '';
            $mirrorUrl = $parts[1] ?? '';
            $lastCheck = $parts[2] ?? '';

            if (empty($url) || empty($lastCheck)) {
                ++$expired;
                continue;
            }

            $lastTs = strtotime($lastCheck);
            if ($lastTs < $threeMonthsAgo - self::cacheJitter($url, 30)) {
                ++$expired;
                continue;
            }

            // 'none' means no mirror was found; store as empty string.
            $this->mirrorUrlsCache[$url] = ($mirrorUrl === 'none') ? '' : $mirrorUrl;
        }

        if ($expired) {
            $this->rewriteMirrorUrlsCache();
            $this->log(sprintf('[Cache] Expired %d mirror url entries for type "%s"', $expired, $this->type));
        }

        if ($this->options['debug']) {
            $this->log(sprintf('[Cache] Loaded %d mirror url entries for type "%s"', count($this->mirrorUrlsCache), $this->type));
        }
    }

    /**
     * Save new mirror url lookups to the cache file.
     */
    protected function saveMirrorUrlsCache(): void
    {
        if (empty($this->options['cacheMirrorUrls'])) {
            return;
        }

        if (empty($this->newMirrorUrls)) {
            return;
        }

        $cacheFile = $this->getMirrorUrlsCacheFile();
        $cacheDir = dirname($cacheFile);

        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }

        $today = date('Y-m-d');
        $lines = '';
        foreach ($this->newMirrorUrls as $entry) {
            $mirrorValue = $entry['mirror'] === '' ? 'none' : $entry['mirror'];
            $lines .= $entry['url'] . "\t" . $mirrorValue . "\t" . $today . "\n";
        }
        file_put_contents($cacheFile, $lines, FILE_APPEND | LOCK_EX);

        $this->log(sprintf('[Cache] Saved %d new mirror url entries for type "%s"', count($this->newMirrorUrls), $this->type));
    }

    /**
     * Get the cache file path for mirror urls of this type.
     */
    protected function getMirrorUrlsCacheFile(): string
    {
        $cachePath = rtrim($this->options['cacheInvalidUrlsPath'] ?? '', '/\\');
        return $cachePath . DIRECTORY_SEPARATOR . 'mirror_urls_' . $this->type . '.txt';
    }

    /**
     * Check if a url has a cached mirror lookup result.
     */
    protected function isMirrorUrlCached(string $url): bool
    {
        if (empty($this->options['cacheMirrorUrls'])) {
            return false;
        }

        return array_key_exists($url, $this->mirrorUrlsCache);
    }

    /**
     * Add a mirror url lookup result to the cache.
     *
     * @param string $url The addon url.
     * @param string $mirrorUrl The mirror url found, or '' if none.
     */
    protected function addMirrorUrl(string $url, string $mirrorUrl): void
    {
        if (empty($this->options['cacheMirrorUrls'])) {
            return;
        }

        // Don't add if already in cache.
        if (array_key_exists($url, $this->mirrorUrlsCache)) {
            return;
        }

        $this->mirrorUrlsCache[$url] = $mirrorUrl;
        $this->newMirrorUrls[] = ['url' => $url, 'mirror' => $mirrorUrl];
    }

    /**
     * Rewrite the mirror urls cache file (after expiry of old entries).
     */
    protected function rewriteMirrorUrlsCache(): void
    {
        $cacheFile = $this->getMirrorUrlsCacheFile();
        $cacheDir = dirname($cacheFile);

        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }

        $today = date('Y-m-d');
        $lines = '';
        foreach ($this->mirrorUrlsCache as $url => $mirrorUrl) {
            $mirrorValue = $mirrorUrl === '' ? 'none' : $mirrorUrl;
            $lines .= $url . "\t" . $mirrorValue . "\t" . $today . "\n";
        }
        file_put_contents($cacheFile, $lines, LOCK_EX);
    }
}
