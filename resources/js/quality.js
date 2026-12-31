// Only check field completeness in the browser. The existing server rules validate the submitted form.
document.addEventListener('alpine:init', () => {
    Alpine.data('qualityMeter', checks => ({
        done: {},
        words: {},
        wordHint(key) {
            const count = this.words[key] ?? 0;
            const target = checks[key].words;
            return count + (count === 1 ? ' word' : ' words') + (count < target ? ' · Aim for at least ' + target : '');
        },
        draftCount: 1,
        score: 0,
        nextTip: '',
        init() {
            this.$nextTick(() => this.updateQuality());
        },
        updateQuality() {
            const fields = this.$root.elements;
            const value = name => fields.namedItem(name)?.value.trim() ?? '';
            const additional = this.$root.querySelectorAll('[name="additional_zip_codes[]"]');
            const complete = (key, check) => {
                if (check.words) {
                    this.words[key] = (value(key).match(/[\p{L}\p{N}]+(?:[’'-][\p{L}\p{N}]+)*/gu) ?? []).length;
                    return this.words[key] >= check.words;
                }
                switch (key) {
                    case 'apply_url':
                        return value('link_type') === 'onsite' || !!value(key);
                    case 'role':
                        return !!(value('title') && value('job_category_id') && value('employment_type_id'));
                    case 'location':
                        return value('workplace') === 'remote' || (/^\d{5}$/.test(value('zip_code'))
                            && Array.from(additional).every(input => /^\d{5}$/.test(input.value)));
                    case 'pay':
                        return !!value('pay_basis') && Math.max(Number(value('minimum')), Number(value('maximum'))) > 0;
                    case 'benefits':
                        return !!value(key) || ['paid_training', 'certification_reimbursement', 'relocation_assistance'].some(name => value(name) === '1')
                            || ['tool_allowance', 'uniform_allowance', 'sign_on_bonus'].some(name => Number(value(name)) > 0);
                    case 'logo':
                    case 'cover':
                        return !!value(key) || (check.done && !fields.namedItem('remove_' + key)?.checked);
                    default:
                        return !!value(key);
                }
            };

            this.draftCount = value('workplace') === 'remote' ? 1 : 1 + additional.length;
            let score = 0;
            let next;
            for (const [key, check] of Object.entries(checks)) {
                this.done[key] = complete(key, check);
                if (this.done[key]) score += check.points;
                else next ??= check.tip;
            }
            this.score = score;
            this.nextTip = next ?? 'All checks complete.';
        },
    }));
});
