<label>Pay basis
    <select name="pay_basis">
        <option value="">Select a pay basis</option>
        @foreach (\App\Enums\PayBasis::cases() as $basis)
            <option value="{{ $basis->value }}" @selected(old('pay_basis', $listing->pay_basis?->value) === $basis->value)>{{ ucfirst(str_replace('_', ' ', $basis->value)) }}</option>
        @endforeach
    </select>
</label>
