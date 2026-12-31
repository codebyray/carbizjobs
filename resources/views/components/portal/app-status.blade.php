@props(['installable'])

<div class="portal-advisory" data-connection-notice hidden>
    <flux:icon.signal-slash class="size-5 shrink-0"/>
    <div role="status" aria-atomic="true">
        <strong data-connection-title></strong>
        <span data-connection-detail></span>
    </div>
    <button type="button" data-connection-retry>Retry</button>
</div>
@if ($installable)
    <div class="portal-advisory" data-update-notice hidden>
        <flux:icon.cloud-arrow-down class="size-5 shrink-0"/>
        <div role="status" aria-atomic="true">
            <strong>App update available</strong>
            <span>Save your work before reloading this page.</span>
        </div>
        <div class="portal-update-actions">
            <button type="button" data-update-later>Later</button>
            <button type="button" data-update-apply>Reload now</button>
        </div>
    </div>
@endif
<template id="portal-status-toast"><x-portal-toast><span data-toast-text></span></x-portal-toast></template>
<template id="portal-status-error"><x-portal-toast :error="true"><span data-toast-text></span></x-portal-toast></template>
