<script>
    (function () {
        const fromInput = document.getElementById('offset_time_from');
        const toInput = document.getElementById('offset_time_to');
        const fromDisplay = document.getElementById('offset_time_from_display');
        const toDisplay = document.getElementById('offset_time_to_display');
        const preview = document.getElementById('offset-hours-preview');
        const rangeLabel = document.getElementById('offset-hours-range');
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

        function setExpanded(displayInput, expanded) {
            displayInput.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }

        function closePickers(except) {
            document.querySelectorAll('[data-offset-picker]').forEach(function (picker) {
                if (picker !== except) {
                    picker.classList.add('hidden');
                    const field = picker.closest('[data-offset-time-field]');
                    const display = field ? field.querySelector('input[readonly]') : null;
                    if (display) setExpanded(display, false);
                }
            });
        }

        function selectedButtonClass(selected) {
            return selected
                ? 'bg-indigo-600 font-semibold text-white'
                : 'text-gray-700 hover:bg-indigo-50 hover:text-indigo-700';
        }

        function renderPicker(picker, hiddenInput, displayInput) {
            const current = minutesOf(hiddenInput.value);
            const selectedHour = current === null ? null : Math.floor(current / 60);
            const selectedMinute = current === null ? null : current % 60;
            const activeHour = selectedHour === null ? 8 : selectedHour;
            const maxMinute = activeHour === 22 ? 0 : 59;
            const hourList = picker.querySelector('[data-offset-hour-list]');
            const minuteList = picker.querySelector('[data-offset-minute-list]');
            const previewLabel = picker.querySelector('[data-offset-picker-preview]');
            if (!hourList || !minuteList) return;

            if (previewLabel) {
                previewLabel.textContent = current === null ? '--:-- --' : displayLabel(hiddenInput.value);
            }

            hourList.innerHTML = '';
            hours.forEach(function (hour) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'mb-0.5 flex w-full items-center justify-center rounded-md px-2 py-1 text-sm ' + selectedButtonClass(hour === selectedHour);
                button.textContent = hourLabel(hour);
                if (hour === selectedHour) button.setAttribute('data-offset-selected', 'hour');
                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    const minute = hour === 22 ? 0 : (selectedMinute === null ? 0 : selectedMinute);
                    hiddenInput.value = String(hour).padStart(2, '0') + ':' + String(minute).padStart(2, '0');
                    syncDisplay(hiddenInput, displayInput);
                    publishTime(hiddenInput);
                    renderPicker(picker, hiddenInput, displayInput);
                    refreshOffsetPreview();
                });
                hourList.appendChild(button);
            });

            minuteList.innerHTML = '';
            minuteList.classList.toggle('grid-cols-6', maxMinute > 0);
            minuteList.classList.toggle('grid-cols-1', maxMinute === 0);
            for (let minute = 0; minute <= maxMinute; minute++) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'w-full rounded-md px-1 py-1 text-center text-sm ' + selectedButtonClass(minute === selectedMinute);
                button.textContent = String(minute).padStart(2, '0');
                if (minute === selectedMinute) button.setAttribute('data-offset-selected', 'minute');
                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    const hour = selectedHour === null ? 8 : selectedHour;
                    hiddenInput.value = String(hour).padStart(2, '0') + ':' + String(minute).padStart(2, '0');
                    syncDisplay(hiddenInput, displayInput);
                    publishTime(hiddenInput);
                    closePickers();
                    refreshOffsetPreview();
                });
                minuteList.appendChild(button);
            }

            revealSelection(picker);
        }

        function revealSelection(picker) {
            picker.querySelectorAll('[data-offset-selected]').forEach(function (selected) {
                const list = selected.closest('[data-offset-hour-list], [data-offset-minute-list]');
                if (!list) return;
                const listRect = list.getBoundingClientRect();
                const selectedRect = selected.getBoundingClientRect();
                if (selectedRect.top < listRect.top) {
                    list.scrollTop -= listRect.top - selectedRect.top + 8;
                } else if (selectedRect.bottom > listRect.bottom) {
                    list.scrollTop += selectedRect.bottom - listRect.bottom + 8;
                }
            });
        }

        function openPicker(displayInput, hiddenInput) {
            const field = displayInput.closest('[data-offset-time-field]');
            const picker = field ? field.querySelector('[data-offset-picker]') : null;
            if (!picker) return;
            closePickers(picker);
            renderPicker(picker, hiddenInput, displayInput);
            picker.classList.remove('hidden');
            setExpanded(displayInput, true);
            picker.scrollIntoView({ block: 'nearest' });
            revealSelection(picker);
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
            const hoursValue = window.offsetDeductedHours();
            if (rangeLabel) {
                const fromLabel = displayLabel(fromInput.value);
                const toLabel = displayLabel(toInput.value);
                rangeLabel.textContent = fromLabel && toLabel
                    ? fromLabel + ' to ' + toLabel
                    : 'Select Time From and Time To';
            }
            if (!preview) return;
            if (hoursValue <= 0) {
                preview.textContent = '—';
                return;
            }
            const minutes = Math.round(hoursValue * 60);
            preview.textContent = String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
        }

        document.querySelectorAll('[data-offset-picker-done]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                closePickers();
            });
        });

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
