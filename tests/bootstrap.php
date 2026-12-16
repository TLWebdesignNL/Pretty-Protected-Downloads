<?php

/**
 * @package     TLWeb.Plugin
 * @subpackage  Fields.Prettyprotecteddownloads
 *
 * @copyright   Copyright (C) 2026 TLWebdesign. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Test bootstrap.
 *
 * The plugin is a Joomla extension with no Composer dependencies, so rather than
 * pulling in a test framework these tests stand up just enough of the Joomla classes
 * the helpers touch: the language and the parameter registry. Each test file runs in
 * its own process with its own temporary site root, so the fixtures of one cannot
 * reach another.
 *
 * What is covered is everything that decides which file a request may reach: the
 * stored value, the storage folder, the download tokens, the record of unsaved
 * uploads, who may edit a field, and the database lookups behind every access
 * decision (run on SQLite, see Database.php). The parts that need a running Joomla
 * (the request handlers, the events, the layouts) are not.
 *
 * Run them all with: php tests/run.php
 */

namespace {
    \define('_JEXEC', 1);
    \define('JPATH_ROOT', getenv('TEST_ROOT') ?: sys_get_temp_dir() . '/prettyprotecteddownloads-test');

    if (!is_dir(JPATH_ROOT)) {
        mkdir(JPATH_ROOT, 0777, true);
    }

    require_once __DIR__ . '/../src/Helper/Entries.php';
    require_once __DIR__ . '/../src/Helper/Storage.php';
    require_once __DIR__ . '/../src/Helper/DownloadTokens.php';
    require_once __DIR__ . '/../src/Helper/PendingUploads.php';
    require_once __DIR__ . '/../src/Helper/PrettyprotecteddownloadsHelper.php';
    require_once __DIR__ . '/../src/Helper/Settings.php';

    /**
     * Assertion counters.
     */
    $GLOBALS['tests_passed'] = 0;
    $GLOBALS['tests_failed'] = 0;

    /**
     * Record one assertion.
     *
     * @param   string  $label  What is being asserted.
     * @param   bool    $ok     Whether it holds.
     *
     * @return  void
     */
    function check(string $label, bool $ok): void
    {
        if ($ok) {
            $GLOBALS['tests_passed']++;
            echo "  ok   $label\n";

            return;
        }

        $GLOBALS['tests_failed']++;
        echo "  FAIL $label\n";
    }

    /**
     * Announce a group of assertions.
     *
     * @param   string  $name  Group name.
     *
     * @return  void
     */
    function group(string $name): void
    {
        echo "$name\n";
    }

    /**
     * Report the totals and exit with a status the runner can act on.
     *
     * @return  void
     */
    function finish(): void
    {
        echo "\n{$GLOBALS['tests_passed']} passed, {$GLOBALS['tests_failed']} failed\n";
        exit($GLOBALS['tests_failed'] === 0 ? 0 : 1);
    }

    /**
     * Whether a callable throws.
     *
     * @param   callable  $fn  The callable.
     *
     * @return  bool
     */
    function throws(callable $fn): bool
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            return true;
        }

        return false;
    }

    /**
     * The time Factory::getDate() reports, or null for now.
     */
    final class TestClock
    {
        public static ?int $now = null;
    }

    /**
     * An in-memory session.
     */
    final class TestSession
    {
        public array $data = [];

        public function get(string $name, $default = null)
        {
            return $this->data[$name] ?? $default;
        }

        public function set(string $name, $value): void
        {
            $this->data[$name] = $value;
        }
    }
}

namespace Joomla\CMS\Language {
    /**
     * Returns the key itself, with the arguments appended, so a test can see which
     * message was chosen.
     */
    class Text
    {
        public static function _($string)
        {
            return $string;
        }

        public static function sprintf($string, ...$args)
        {
            return $string . ':' . implode(',', $args);
        }
    }
}

namespace Joomla\CMS\Plugin {
    class PluginHelper
    {
        public static function getPlugin($type, $name = null)
        {
            return null;
        }
    }
}

namespace Joomla\CMS\User {
    /**
     * A user with a fixed set of access levels and granted permissions.
     */
    class User
    {
        public bool $guest;

        /**
         * @param   int[]     $levels  The view levels.
         * @param   string[]  $grants  "action asset" pairs that are allowed; "core.admin" alone for a super user.
         * @param   int       $id      The user id; 0 is a guest.
         */
        public function __construct(private array $levels = [1], private array $grants = [], public int $id = 0)
        {
            $this->guest = $id === 0;
        }

        public function getAuthorisedViewLevels(): array
        {
            return $this->levels;
        }

        public function authorise($action, $asset = null): bool
        {
            return \in_array($asset === null ? $action : $action . ' ' . $asset, $this->grants, true);
        }
    }
}

namespace Joomla\CMS\Access {
    /**
     * Who is a super user: the ids in $superUsers hold core.admin, nobody holds anything else.
     */
    class Access
    {
        public static array $superUsers = [];

        public static function check($userId, $action, $assetKey = null, $preload = true): bool
        {
            return $action === 'core.admin' && \in_array((int) $userId, self::$superUsers, true);
        }
    }
}

namespace Joomla\CMS {
    /**
     * The clock the visibility checks read; set TestClock::$now to move it.
     */
    class Factory
    {
        public static function getDate(): object
        {
            return new class () {
                public function toSql(): string
                {
                    return gmdate('Y-m-d H:i:s', \TestClock::$now ?? time());
                }
            };
        }
    }
}

namespace Joomla\CMS\Extension {
    interface ExtensionManagerInterface
    {
        public function bootComponent($component);
    }
}

namespace Joomla\CMS\Categories {
    interface CategoryServiceInterface
    {
        public function getCategory(array $options = [], $section = '');
    }
}

namespace Joomla\Registry {
    class Registry
    {
        private array $data;

        public function __construct($data = [])
        {
            $this->data = \is_string($data) ? (json_decode($data, true) ?: []) : (array) $data;
        }

        public function get($path, $default = null)
        {
            return $this->data[$path] ?? $default;
        }
    }
}
