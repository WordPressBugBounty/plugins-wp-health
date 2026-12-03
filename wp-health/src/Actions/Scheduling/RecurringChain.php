<?php
namespace WPUmbrella\Actions\Scheduling;

defined('ABSPATH') or die('Cheatin&#8217; uh?');

/**
 * Keeps exactly one recurring Action Scheduler chain per hook.
 *
 * Every lookup and cancellation here filters on the hook only. Passing the
 * group makes Action Scheduler join its groups table, and a site whose groups
 * table lost its AUTO_INCREMENT stores every action with group_id 0, which
 * that join never matches: the chain becomes invisible, a new one is
 * scheduled on every check and none of them can be cancelled. Each of our
 * hooks belongs to a single group, so the hook alone identifies the chain.
 */
class RecurringChain
{
    const CHECK_INTERVAL_SECONDS = 300;

    /**
     * The schedulers run on every request. Checking at most once per window
     * keeps the queries off most page loads and narrows the race below.
     *
     * @param string $hook
     * @return bool false when another request checked the hook within the window
     */
    public static function claimCheck($hook)
    {
        $key = self::checkKey($hook);

        if (false !== get_transient($key)) {
            return false;
        }

        set_transient($key, 1, self::CHECK_INTERVAL_SECONDS);

        return true;
    }

    /**
     * @param string $hook
     * @return void
     */
    public static function forgetCheck($hook)
    {
        delete_transient(self::checkKey($hook));
    }

    /**
     * Two pending recurring instances mean two chains: a check ran in the gap
     * between a run being marked complete and its next instance being created,
     * and both chains would repeat forever. They are all cancelled and a
     * single one is scheduled again.
     *
     * Single actions sharing the hook (the TLS probe's degraded fallback) are
     * not chains and are not counted.
     *
     * @param string $hook
     * @param string $group
     * @param int $interval
     * @param int $firstRunAt
     * @return void
     */
    public static function ensureSingle($hook, $group, $interval, $firstRunAt)
    {
        $pending = as_get_scheduled_actions([
            'hook' => $hook,
            'status' => 'pending',
            'per_page' => 3,
        ]);

        $chains = count(array_filter($pending, function ($action) {
            return $action->get_schedule()->is_recurring();
        }));

        if ($chains === 1) {
            return;
        }

        if ($chains > 1) {
            self::cancel($hook);
        }

        // Unique also refuses the insert while an instance is in progress,
        // since that instance schedules its own successor when it completes.
        as_schedule_recurring_action($firstRunAt, $interval, $hook, [], $group, true);
    }

    /**
     * @param string $hook
     * @return void
     */
    public static function cancel($hook)
    {
        as_unschedule_all_actions($hook);
    }

    /**
     * @param string $hook
     * @return string
     */
    protected static function checkKey($hook)
    {
        return 'wp_umbrella_checked_' . $hook;
    }
}
