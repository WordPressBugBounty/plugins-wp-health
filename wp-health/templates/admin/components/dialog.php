<?php

if (!defined('ABSPATH')) {
    exit;
}

$wpUmbrellaWipeName = $whiteLabel->getPluginName();
?>
<div class="js-wpu-modal wpu-modal fixed inset-0 z-[100000] items-center justify-center bg-ds-neutral-900/40 px-4" role="dialog" aria-modal="true" aria-labelledby="wpu-modal-title" aria-describedby="wpu-modal-text">
	<div class="wpu-modal-panel relative w-full max-w-md rounded-xl border border-solid border-ds-neutral-100 bg-white px-8 pb-8 pt-10 text-center">
		<button type="button" class="js-wpu-modal-close absolute right-3 top-3 grid h-8 w-8 cursor-pointer place-items-center rounded-md border-0 bg-transparent p-0 text-ds-neutral-500 hover:bg-ds-neutral-50 hover:text-ds-neutral-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50" aria-label="<?php echo esc_attr__('Close', 'wp-health'); ?>">
			<svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
		</button>
		<div class="js-wpu-modal-emblem wpu-sec-emblem is-sealed mx-auto">
			<span class="wpu-sec-ring wpu-sec-ring-outer"></span>
			<span class="wpu-sec-ring wpu-sec-ring-inner"></span>
			<svg class="wpu-sec-shield" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M12 3l7 3v5c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
				<path class="js-wpu-modal-mark wpu-dlg-mark" d="M9.2 12.2l1.9 1.9 3.7-3.9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
		</div>
		<h2 id="wpu-modal-title" class="js-wpu-modal-title m-0 mt-2 text-xl font-semibold text-[rgb(0,19,61)]"></h2>
		<p id="wpu-modal-text" class="js-wpu-modal-text m-0 mt-2 text-sm text-ds-neutral-700"></p>
		<p class="js-wpu-modal-chip m-0 mt-4 hidden max-w-full items-center gap-2 rounded-md bg-ds-neutral-50 px-3 py-1.5 text-sm text-ds-neutral-700">
			<span class="js-wpu-modal-site truncate font-medium text-ds-neutral-900"></span>
			<svg class="js-wpu-modal-arrow h-3.5 w-3.5 shrink-0 text-ds-neutral-500" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
			<span class="js-wpu-modal-ws truncate font-medium text-ds-neutral-900"></span>
		</p>
		<div class="mt-6 flex flex-col gap-2">
			<a href="#" role="button" class="wpu-press js-wpu-modal-go flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-lg bg-ds-primary-500 px-5 text-sm font-medium text-white no-underline hover:bg-ds-primary-700 hover:text-white focus:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50 focus-visible:ring-offset-2">
				<span class="js-wpu-modal-go-label"></span>
				<svg class="js-wpu-modal-go-icon h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
			</a>
			<button type="button" class="wpu-press js-wpu-modal-alt hidden h-11 w-full cursor-pointer items-center justify-center rounded-lg border border-solid border-ds-neutral-100 bg-white px-5 text-sm font-medium text-ds-neutral-900 hover:bg-ds-neutral-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50"></button>
		</div>
	</div>
</div>

<div class="js-wpu-brand-wipe wpu-brand-wipe wpu-brand-bg pointer-events-none fixed inset-0 z-[100001] flex items-center justify-center" aria-hidden="true">
	<div class="js-wpu-brand-mark wpu-brand-mark flex items-center gap-3 text-white">
		<span class="grid h-12 w-12 place-items-center rounded-xl bg-white/15 text-xl font-semibold"><?php echo esc_html(function_exists('mb_substr') ? mb_substr($wpUmbrellaWipeName, 0, 1) : substr($wpUmbrellaWipeName, 0, 1)); ?></span>
		<span class="text-2xl font-semibold"><?php echo esc_html($wpUmbrellaWipeName); ?></span>
	</div>
</div>

<div class="js-wpu-toast wpu-toast fixed right-5 top-[52px] z-[100000] flex max-w-sm items-center gap-3 rounded-lg bg-ds-neutral-900 py-3 pl-3 pr-4 text-sm font-medium text-white" role="status" aria-live="polite">
	<span class="js-wpu-toast-ok grid h-6 w-6 shrink-0 place-items-center rounded-full bg-ds-success-500"><svg class="h-3.5 w-3.5 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg></span>
	<span class="js-wpu-toast-ko hidden grid h-6 w-6 shrink-0 place-items-center rounded-full bg-ds-destructive-500"><svg class="h-3.5 w-3.5 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg></span>
	<span class="js-wpu-toast-text"></span>
</div>
