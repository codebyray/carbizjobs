<dialog id="portal-install" aria-labelledby="install-title" aria-describedby="install-description"
    data-worker="{{ route('portal.worker', absolute: false) }}">
    <form method="dialog" class="employer">
        <header>
            <img src="/images/portal-180.png" width="58" height="58" alt="">
            <div>
                <span>Car Business Jobs</span>
                <h2 id="install-title">Install the app</h2>
            </div>
            <button type="submit" aria-label="Close installation guide" autofocus><flux:icon.x-mark class="size-5"/></button>
        </header>
        <div class="install-body">
            <p id="install-description">Open your dashboard from your home screen or desktop. Account access requires an internet connection.</p>
            <p role="status" data-install-status hidden></p>
            <div data-install-guide>
                <details name="install-device" data-device="ios">
                    <summary><flux:icon.device-phone-mobile class="size-5"/> iPhone or iPad</summary>
                    <ol>
                        <li>In <strong>Safari</strong>, open the page menu and tap <strong class="whitespace-nowrap"><flux:icon.arrow-up-on-square class="inline size-4"/> Share</strong>.</li>
                        <li>Choose <strong>Add to Home Screen</strong>.</li>
                        <li>Turn on <strong>Open as Web App</strong> if shown, then tap <strong>Add</strong>.</li>
                    </ol>
                </details>
                <details name="install-device" data-device="android">
                    <summary><flux:icon.device-phone-mobile class="size-5"/> Android</summary>
                    <ol>
                        <li>Open this page in <strong>Chrome</strong> and tap the three-dot menu.</li>
                        <li>Choose <strong>Install app</strong>, <strong>Install and create shortcut</strong> or <strong>Add to Home screen</strong>.</li>
                        <li>Tap <strong>Install</strong> to confirm.</li>
                    </ol>
                </details>
                <details name="install-device" data-device="desktop">
                    <summary><flux:icon.computer-desktop class="size-5"/> Desktop</summary>
                    <ol>
                        <li>Open this page in <strong>Chrome</strong> or <strong>Edge</strong>.</li>
                        <li>Select the install icon in the address bar or the install option in the browser menu.</li>
                        <li>Confirm with <strong>Install</strong>. In Safari on Mac, choose <strong>File → Add to Dock</strong>.</li>
                    </ol>
                </details>
            </div>
            <footer>
                <button class="em-btn" type="submit" data-install-close>Got it</button>
                <button class="em-btn primary" type="button" data-install-prompt hidden>
                    <flux:icon.arrow-down-tray class="size-4"/> Install app
                </button>
            </footer>
        </div>
    </form>
</dialog>
<template id="portal-installed"><x-portal-toast message="Car Business Jobs installed." /></template>
