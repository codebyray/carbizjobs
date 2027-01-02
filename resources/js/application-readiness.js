document.addEventListener('alpine:init', () => {
    Alpine.data('applicationReadiness', (resume, work, outdated) => ({
        reviewing: false,
        resume,
        work,
        hasExperience: false,
        hasLetter: false,
        required: 0,
        missing: 0,
        invalidOptional: false,
        qualifications: 0,
        answered: 0,

        get olderPdf() {
            return outdated.includes(this.resume);
        },

        get ready() {
            return !!(this.resume || this.hasExperience) && !this.missing && !this.invalidOptional;
        },

        checkMaterials() {
            const form = this.$refs.application;
            const experience = this.$refs.experience;
            this.hasExperience = !!experience.value.trim();
            experience.setCustomValidity(!this.resume && experience.value && !this.hasExperience
                ? 'Describe your experience or choose a resume.' : '');
            this.hasLetter = !!this.$refs.letter.value.trim();

            const questions = [...form.querySelectorAll('[id^="answer-"][required]')];
            for (const field of questions) {
                field.setCustomValidity(field.value && !field.value.trim() ? 'Enter an answer.' : '');
            }
            this.required = questions.length;
            this.missing = questions.filter(field => !field.validity.valid).length;

            this.invalidOptional = !!form.querySelector('[id^="answer-"]:optional:invalid');
            const optional = [...form.querySelectorAll('select[id^="qualification-"]')];
            this.qualifications = optional.length;
            this.answered = optional.filter(field => field.value).length;
        },

        focusMissing() {
            const field = this.resume || this.hasExperience
                ? this.$refs.application.querySelector('[id^="answer-"]:invalid')
                : this.$refs.experience;
            field?.focus();
        },
    }));
});
