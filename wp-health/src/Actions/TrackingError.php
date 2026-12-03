<?php
namespace WPUmbrella\Actions;

use WPUmbrella\Actions\Scheduling\RecurringChain;
use WPUmbrella\Core\Hooks\DeactivationHook;
use WPUmbrella\Core\Hooks\ExecuteHooks;

/**
 * Keeps the recurring job that ships the captured PHP errors scheduled.
 *
 * Runs on every request, admin or not: a site whose owner never opens
 * wp-admin still has to report its errors.
 */
class TrackingError implements ExecuteHooks, DeactivationHook
{
    const ACTION_HOOK = 'wp_umbrella_send_errors';

    const GROUP = 'umbrella_errors';

    const INTERVAL_SECONDS = 900;

    public function hooks()
    {
        // Action Scheduler only initializes its data store on init priority 1,
        // so any as_*_action() call before that emits doing_it_wrong notices.
        add_action('init', [$this, 'schedule'], 20);
    }

    public function schedule()
    {
        if (!function_exists('as_get_scheduled_actions') || !function_exists('as_schedule_recurring_action')) {
            return;
        }

        if (!RecurringChain::claimCheck(self::ACTION_HOOK)) {
            return;
        }

        if (!get_option('wp_health_allow_tracking')) {
            RecurringChain::cancel(self::ACTION_HOOK);

            return;
        }

        // Spread the fleet over the minute instead of having every install
        // hit the API on the same second.
        RecurringChain::ensureSingle(self::ACTION_HOOK, self::GROUP, self::INTERVAL_SECONDS, time() + mt_rand(0, 60));
    }

    public function unschedule()
    {
        if (!function_exists('as_unschedule_all_actions')) {
            return;
        }

        RecurringChain::cancel(self::ACTION_HOOK);
        RecurringChain::forgetCheck(self::ACTION_HOOK);
    }

    public function deactivate()
    {
        $this->unschedule();
    }
}
