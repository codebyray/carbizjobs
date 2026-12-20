<dialog id="job-report" class="report-dialog" aria-labelledby="report-title" aria-describedby="report-job-title">
    <form class="employer em-fields" method="POST">
        @csrf
        <header>
            <h2 id="report-title"><flux:icon.flag class="size-5"/> Report a job</h2>
            <p id="report-job-title"></p>
            <button type="button" class="dismiss" aria-label="Close report" data-cancel><flux:icon.x-mark/></button>
        </header>
        <x-board.report-fields modal/>
        <div class="em-row">
            <button type="button" class="em-btn" data-cancel>Cancel</button>
            <button type="submit" class="em-btn primary">Send report</button>
        </div>
    </form>
</dialog>
