<details class="practice-hint answer-picker"
         x-data="answerPicker(@js(route('interviews.answers.choices')), @js($target))"
         @toggle="if ($el.open) load()" @input.stop>
    <summary>Use a saved example</summary>
    <div class="answer-evidence">
        <label x-show="choices.length" x-cloak>Answer library
            <select @change="preview($event.target.value)" :disabled="loading">
                <option value="">Choose an answer or accomplishment</option>
                <template x-for="choice in choices" :key="choice.url">
                    <option :value="choice.url" x-text="choice.label"></option>
                </template>
            </select>
        </label>
        <p role="status" x-show="message" x-text="message"></p>
        <p x-show="text" x-text="text" class="whitespace-pre-line"></p>
        <div class="em-row">
            <button type="button" class="em-btn compact" x-show="text" x-cloak @click="append()">Append to {{ $target === 'answer' ? 'answer' : 'talking points' }}</button>
            <a class="em-link" href="{{ route('interviews.answers.index') }}" target="_blank" rel="noopener noreferrer">Open answer library ↗</a>
        </div>
    </div>
</details>
