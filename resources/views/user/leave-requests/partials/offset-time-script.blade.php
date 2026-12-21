<script>
    (function () {
        const fromInput = document.getElementById('offset_time_from');
        const toInput = document.getElementById('offset_time_to');
        const fromDisplay = document.getElementById('offset_time_from_display');
        const toDisplay = document.getElementById('offset_time_to_display');
        const preview = document.getElementById('offset-hours-preview');
        const windowError = document.getElementById('offset-time-window-error');
        const typeSelect = document.getElementById('type');
        const windowStart = 8 * 60;
        const windowEnd = 22 * 60;
        const hours = [8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22];
        if (!fromInput || !toInput || !fromDisplay || !toDisplay) return;

        function minutesOf(value) {
            const match = String(value || '').match(/^(\d{2}):(\d{2})/);
            if (!match) return null;
            return (parseInt(match[1], 10) * 60) + parseInt(match[2], 10);
        }

        function insideWindow(minutes) {
            return minutes !== null && minutes >= windowStart && minutes <= windowEnd;
        }

        function displayLabel(value) {
            const minutes = minutesOf(value);
            if (minutes === null) return '';
            const hour = Math.floor(minutes / 60);
            const minute = minutes % 60;
            const hour12 = hour % 12 === 0 ? 12 : hour % 12;
            return String(hour12).padStart(2, '0') + ':' + String(minute).padStart(2, '0') + ' ' + (hour < 12 ? 'AM' : 'PM');
        }

        function hourLabel(hour) {
            const hour12 = hour % 12 === 0 ? 12 : hour % 12;
            return hour12 + ' ' + (hour < 12 ? 'AM' : 'PM');
        }

        function syncDisplay(hiddenInput, displayInput) {
            const minutes = minutesOf(hiddenInput.value);
            if (!insideWindow(minutes)) {
                hiddenInput.value = '';
            }
            displayInput.value = displayLabel(hiddenInput.value);
        }

        function publishTime(hiddenInput) {
            hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function closePickers(except) {
            document.querySelectorAll('[data-offset-picker]').forEach(function (picker) {
                if (picker !== except) picker.classList.add('hidden');
            });
        }

        function renderPicker(picker, hiddenInput, displayInput) {
            const current = minutesOf(hiddenInput.value);
            const selectedHour = current === null ? 8 : Math.floor(current / 60);
            const selectedMinute = current === null ? 0 : current % 60;
            const maxMinute = selectedHour === 22 ? 0 : 59;
            picker.innerHTML = '';

            const grid = document.createElement('div');
            grid.className = 'grid grid-cols-2';

            const hourCol = document.createElement('div');
            hourCol.className = 'max-h-56 overflow-y-auto border-r border-gray-100 py-1';
            hours.forEach(function (hour) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'block w-full px-3 py-2 text-left text-sm ' + (hour === selectedHour ? 'bg-indigo-50 font-semibold text-indigo-700' : 'text-gray-700 hover:bg-gray-50');
                button.textContent = hourLabel(hour);
                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    const minute = hour === 22 ? 0 : Math.min(selectedMinute, 59);
                    hiddenInput.value = String(hour).padStart(2, '0') + ':' + String(minute).padStart(2, '0');
                    syncDisplay(hiddenInput, displayInput);
                    publishTime(hiddenInput);
                    renderPicker(picker, hiddenInput, displayInput);
                    refreshOffsetPreview();
                });
                hourCol.appendChild(button);
            });

            const minuteCol = document.createElement('div');
            minuteCol.className = 'max-h-56 overflow-y-auto py-1';
            for (let minute = 0; minute <= maxMinute; minute++) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'block w-full px-3 py-2 text-left text-sm ' + (minute === selectedMinute ? 'bg-indigo-50 font-semibold text-indigo-700' : 'text-gray-700 hover:bg-gray-50');
                button.textContent = String(minute).padStart(2, '0');
                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    const hour = current === null ? 8 : selectedHour;
                    hiddenInput.value = String(hour).padStart(2, '0') + ':' + String(minute).padStart(2, '0');
                    syncDisplay(hiddenInput, displayInput);
                    publishTime(hiddenInput);
                    picker.classList.add('hidden');
                    refreshOffsetPreview();
                });
                minuteCol.appendChild(button);
            }

            grid.appendChild(hourCol);
            grid.appendChild(minuteCol);
            picker.appendChild(grid);
        }

        function openPicker(displayInput, hiddenInput) {
            const field = displayInput.closest('[data-offset-time-field]');
            const picker = field ? field.querySelector('[data-offset-picker]') : null;
            if (!picker) return;
            closePickers(picker);
            renderPicker(picker, hiddenInput, displayInput);
            picker.classList.remove('hidden');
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
            const required = Boolean(typeSelect && typeSelect.value === 'offset');
            fromDisplay.required = required;
            toDisplay.required = required;
            const message = offsetRangeError();
            const fromMinutes = minutesOf(fromInput.value);
            const toMinutes = minutesOf(toInput.value);
            fromDisplay.setCustomValidity(required && fromMinutes === null ? 'Please choose a Time From.' : '');
            if (required && toMinutes === null) {
                toDisplay.setCustomValidity('Please choose a Time To.');
            } else if (fromMinutes !== null && toMinutes !== null && toMinutes <= fromMinutes) {
                toDisplay.setCustomValidity('Time To must be later than Time From.');
            } else {
                toDisplay.setCustomValidity('');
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
            syncDisplay(fromInput, fromDisplay);
            syncDisplay(toInput, toDisplay);
            syncOffsetTimeRequirement();
            if (!preview) return;
            const hoursValue = window.offsetDeductedHours();
            if (hoursValue <= 0) {
                preview.textContent = '—';
                return;
            }
            const minutes = Math.round(hoursValue * 60);
            preview.textContent = String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
        }

        fromDisplay.addEventListener('click', function () { openPicker(fromDisplay, fromInput); });
        fromDisplay.addEventListener('focus', function () { openPicker(fromDisplay, fromInput); });
        toDisplay.addEventListener('click', function () { openPicker(toDisplay, toInput); });
        toDisplay.addEventListener('focus', function () { openPicker(toDisplay, toInput); });
        document.addEventListener('click', function (event) {
            const target = event.target;
            if (!(target instanceof Element) || !target.isConnected) return;
            if (!target.closest('[data-offset-time-field]')) closePickers();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') closePickers();
        });
        if (typeSelect) typeSelect.addEventListener('change', refreshOffsetPreview);
        refreshOffsetPreview();
    })();
</script>
