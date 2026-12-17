<div class="rounded-xl border border-maroon-900/15 bg-cream-50 p-4 space-y-2.5" data-consent-group>
    <p class="text-xs font-semibold uppercase tracking-wider text-maroon-800">
        Terms, Conditions &amp; Data Privacy Consent
    </p>
    <p class="text-xs leading-relaxed text-maroon-800/80">
        By submitting this application, I certify that all information and supporting documents provided are true, complete, and accurate.
        I understand that my personal details and records will be processed by authorized EVSU Ormoc Campus offices (Program Coordinator where applicable, Department Head, SASO, Campus Director, Registrar, and Guidance Office) solely for Leave of Absence evaluation and academic record management in accordance with university policies and the Data Privacy Act of 2012 (RA 10173).
        I also acknowledge the minimum 1-month leave requirement, the 12-month maximum degree allowance, and my responsibility to enroll at the Registrar or file an extension/update before my leave expires.
    </p>

    <label for="consent" class="flex items-start gap-3 cursor-pointer pt-1">
        <input id="consent"
               name="consent"
               type="checkbox"
               value="1"
               required
               @checked(old('consent'))
               data-consent-checkbox
               class="mt-0.5 h-4 w-4 shrink-0 rounded border-maroon-900/30 text-maroon-800 focus:ring-maroon-700">
        <span class="text-sm font-medium text-maroon-900">
            I have read and agree to the Terms, Conditions, and Data Privacy Notice, and confirm that all details submitted are accurate.
            <span class="text-red-600">*</span>
        </span>
    </label>

    @error('consent')
        <p class="text-sm text-maroon-600">{{ $message }}</p>
    @enderror
</div>

@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-consent-checkbox]').forEach(function (checkbox) {
        const form = checkbox.closest('form');
        if (!form) return;
        const submitBtn = form.querySelector('[data-consent-submit]');
        if (!submitBtn) return;

        const sync = function () {
            submitBtn.disabled = !checkbox.checked;
        };

        checkbox.addEventListener('change', sync);
        sync();
    });
});
</script>
@endonce
