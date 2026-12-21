<script>
    (function () {
        const fromInput = document.getElementById('offset_time_from');
        const toInput = document.getElementById('offset_time_to');
        const preview = document.getElementById('offset-hours-preview');
        const windowError = document.getElementById('offset-time-window-error');
        const typeSelect = document.getElementById('type');
        const windowStart = 8 * 60;
        const windowEnd = 22 * 60;
        if (!fromInput || !toInput) return;

        function minutesOf(value) {
            const match = String(value || '').match(/^(\d{2}):(\d{2})/);
            if (!match) return null;
            return (parseInt(match[1], 10) * 60) + parseInt(match[2], 10);
        }

        function insideWindow(minutes) {
            return minutes !== null && minutes >= windowStart && minutes <= windowEnd;
        }

        function offsetRangeError() {
            if (!typeSelect || typeSelect.value !== 'offset') return '';
            const from = minutesOf(fromInput.value);
            const to = minutesOf(toInput.value);
            if (from === null || to === null) return '';
            if (!insideWindow(from) || !insideWindow(to)) {
                return 'Offset time must be between 8:00 AM and 10:00 PM.';
            }
            if (to <= from) {
                return 'Time To must be later than Time From.';
            }
            return '';
        }

        function syncOffsetTimeRequirement() {
            const required = typeSelect && typeSelect.value === 'offset';
            fromInput.required = required;
            toInput.required = required;
            const message = offsetRangeError();
            const fromMinutes = minutesOf(fromInput.value);
            const toMinutes = minutesOf(toInput.value);
            fromInput.setCustomValidity(fromMinutes !== null && !insideWindow(fromMinutes) ? 'Offset time must be between 8:00 AM and 10:00 PM.' : '');
            if (toMinutes !== null && !insideWindow(toMinutes)) {
                toInput.setCustomValidity('Offset time must be between 8:00 AM and 10:00 PM.');
            } else if (fromMinutes !== null && toMinutes !== null && toMinutes <= fromMinutes) {
                toInput.setCustomValidity('Time To must be later than Time From.');
            } else {
                toInput.setCustomValidity('');
            }
            if (windowError) {
                windowError.textContent = message;
                windowError.classList.toggle('hidden', message === '');
            }
        }

        window.offsetDeductedHours = function () {
            const from = minutesOf(fromInput.value);
            const to = minutesOf(toInput.value);
            if (!insideWindow(from) || !insideWindow(to) || to <= from) return 0;
            return (to - from) / 60;
        };

        function refreshOffsetPreview() {
            syncOffsetTimeRequirement();
            if (!preview) return;
            const hours = window.offsetDeductedHours();
            if (hours <= 0) {
                preview.textContent = '—';
                return;
            }
            const minutes = Math.round(hours * 60);
            preview.textContent = String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
        }

        fromInput.addEventListener('input', refreshOffsetPreview);
        fromInput.addEventListener('change', refreshOffsetPreview);
        toInput.addEventListener('input', refreshOffsetPreview);
        toInput.addEventListener('change', refreshOffsetPreview);
        if (typeSelect) typeSelect.addEventListener('change', refreshOffsetPreview);
        refreshOffsetPreview();
    })();
</script>
