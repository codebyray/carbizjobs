<button type="button" class="em-btn" @click="move(index - 1)" :hidden="all || index === 0" x-cloak>
    <flux:icon.arrow-left class="size-4"/> Back
</button>
<button type="button" class="em-btn primary" @click="next()" :hidden="all || last" x-cloak>
    <span x-text="last ? '' : 'Next · ' + labels[index + 1]"></span> <flux:icon.arrow-right class="size-4"/>
</button>
<small :hidden="all || last" x-cloak>Changes are saved on the last screen.</small>
