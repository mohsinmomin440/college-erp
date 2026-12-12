<div class="space-y-6">
    <nav class="flex flex-wrap gap-2 border-b border-slate-200 pb-3 dark:border-slate-800">
        @foreach ([
            'college' => 'College Profile',
            'attendance' => 'Attendance',
            'fees' => 'Fees',
            'exams' => 'Exams & Leave',
            'risk' => 'Risk Weights',
            'mail' => 'Mail & Diagnostics',
        ] as $key => $label)
            <button type="button"
                    wire:click="switchTab('{{ $key }}')"
                    @class([
                        'rounded-lg px-3 py-1.5 text-sm font-medium transition-colors',
                        'bg-indigo-600 text-white' => $tab === $key,
                        'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => $tab !== $key,
                    ])>
                {{ $label }}
            </button>
        @endforeach
    </nav>

    @if ($tab === 'college')
        <x-ui.card title="College profile & PDF branding" description="Appears across receipts, marksheets, hall tickets, certificates, ID cards, and exported PDF reports.">
            <form wire:submit="saveCollege" class="space-y-4" novalidate>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input name="college.name" label="College name" wire:model="college.name" maxlength="160" required />
                    <x-form.input name="college.short_name" label="Short name / acronym" wire:model="college.short_name" maxlength="30" required />
                </div>

                <x-form.textarea name="college.address" label="Address" wire:model="college.address" rows="2" maxlength="500" />

                <div class="grid gap-4 sm:grid-cols-3">
                    <x-form.input name="college.phone" label="Phone" wire:model="college.phone" maxlength="30" />
                    <x-form.input type="email" name="college.email" label="Contact email" wire:model="college.email" maxlength="160" />
                    <x-form.input name="college.website" label="Website URL" wire:model="college.website" placeholder="https://example.edu.in" maxlength="200" />
                </div>

                <div class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-form.file name="college.logo" label="College logo (PNG or JPG, max 1 MB)" wire:model="college.logo" />

                    @if ($logoDataUri)
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-800 dark:bg-slate-800/50">
                            <div class="flex items-center gap-3">
                                <img src="{{ $logoDataUri }}" alt="College logo" class="h-12 w-auto rounded border border-slate-200 bg-white p-1">
                                <span class="text-xs text-slate-600 dark:text-slate-300">Current logo shown on PDF headers</span>
                            </div>
                            <x-ui.button type="button" size="sm" variant="secondary"
                                         wire:click="removeLogo"
                                         wire:confirm="Remove the uploaded college logo?">
                                Remove logo
                            </x-ui.button>
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary"
                                 wire:click="resetSection('college')"
                                 wire:confirm="Reset college profile fields to defaults?">
                        Reset to defaults
                    </x-ui.button>
                    <x-ui.button type="submit" loading="saveCollege">Save college profile</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @elseif ($tab === 'attendance')
        <x-ui.card title="Attendance rules" description="Thresholds, marking deadlines, and QR check-in windows.">
            <form wire:submit="saveAttendance" class="space-y-4" novalidate>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-form.input type="number" name="attendance.min_percent" label="Minimum required (%)" wire:model="attendance.min_percent" min="1" max="100" required />
                    <x-form.input type="number" name="attendance.warn_buffer" label="Warning buffer (%)" wire:model="attendance.warn_buffer" min="0" max="50" required />
                    <x-form.input type="number" name="attendance.edit_window_hours" label="Edit window (hours)" wire:model="attendance.edit_window_hours" min="0" max="720" required />
                    <x-form.input type="number" name="attendance.alert_cooldown_days" label="Shortage alert cooldown (days)" wire:model="attendance.alert_cooldown_days" min="1" max="90" required />
                    <x-form.input type="number" name="attendance.qr_token_ttl_seconds" label="QR token TTL (seconds)" wire:model="attendance.qr_token_ttl_seconds" min="15" max="600" required />
                    <x-form.input type="number" name="attendance.qr_window_minutes" label="QR scan grace window (min)" wire:model="attendance.qr_window_minutes" min="0" max="120" required />
                </div>

                <div class="grid gap-3 pt-2 sm:grid-cols-3">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input type="checkbox" wire:model="attendance.leave_counts_as_present" class="rounded border-slate-300 text-indigo-600">
                        Approved leave counts as present
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input type="checkbox" wire:model="attendance.late_counts_as_present" class="rounded border-slate-300 text-indigo-600">
                        Late arrival counts as present
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input type="checkbox" wire:model="attendance.allow_sunday" class="rounded border-slate-300 text-indigo-600">
                        Allow Sunday sessions
                    </label>
                </div>

                <div class="flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary"
                                 wire:click="resetSection('attendance')"
                                 wire:confirm="Reset attendance settings to defaults?">
                        Reset to defaults
                    </x-ui.button>
                    <x-ui.button type="submit" loading="saveAttendance">Save attendance settings</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @elseif ($tab === 'fees')
        <x-ui.card title="Fee & fine rules" description="Late fee fines, grace period, reminder timing, and online payment expiry.">
            <form wire:submit="saveFees" class="space-y-4" novalidate>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-form.input name="fees.fine_per_day" label="Late fine per day (₹)" wire:model="fees.fine_per_day" hint="Stored cleanly in integer paise." required />
                    <x-form.input type="number" name="fees.grace_days" label="Grace days after due date" wire:model="fees.grace_days" min="0" max="90" required />
                    <x-form.input name="fees.max_fine" label="Maximum fine cap (₹)" wire:model="fees.max_fine" required />
                    <x-form.input type="number" name="fees.reminder_days_before" label="Reminder days before due date" wire:model="fees.reminder_days_before" min="0" max="60" required />
                    <x-form.input type="number" name="fees.online_expiry_minutes" label="Online payment expiry (minutes)" wire:model="fees.online_expiry_minutes" min="5" max="1440" required />
                </div>

                <div class="flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary"
                                 wire:click="resetSection('fees')"
                                 wire:confirm="Reset fee settings to defaults?">
                        Reset to defaults
                    </x-ui.button>
                    <x-ui.button type="submit" loading="saveFees">Save fee settings</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @elseif ($tab === 'exams')
        <x-ui.card title="Exam, certificate & leave rules" description="ATKT limits, hall ticket fee gating, revaluation window, TC deactivation, and leave backdating.">
            <form wire:submit="saveExams" class="space-y-4" novalidate>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input type="number" name="exams.atkt_limit" label="ATKT failed-subject limit" wire:model="exams.atkt_limit" min="0" max="10" required />
                    <x-form.input type="number" name="exams.revaluation_window_days" label="Revaluation window after result publication (days)" wire:model="exams.revaluation_window_days" min="0" max="90" required />
                    <x-form.input type="number" name="exams.tc_deactivate_after_days" label="Deactivate TC student account after (days)" wire:model="exams.tc_deactivate_after_days" min="0" max="365" required />
                    <x-form.input type="number" name="exams.leave_backdate_days" label="Student leave backdate limit (days)" wire:model="exams.leave_backdate_days" min="0" max="90" required />
                </div>

                <label class="inline-flex items-center gap-2 pt-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" wire:model="exams.block_hall_ticket_if_defaulter" class="rounded border-slate-300 text-indigo-600">
                    Block hall ticket issuance for fee defaulters unless overridden
                </label>

                <div class="flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary"
                                 wire:click="resetSection('exams')"
                                 wire:confirm="Reset exam and certificate settings to defaults?">
                        Reset to defaults
                    </x-ui.button>
                    <x-ui.button type="submit" loading="saveExams">Save exam settings</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @elseif ($tab === 'risk')
        <x-ui.card title="Student risk scoring weights & thresholds" description="Four weights must add up to 100. Score ≥ High is High Risk; ≥ Medium is Medium Risk.">
            <form wire:submit="saveRisk" class="space-y-4" novalidate>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input type="number" name="risk.attendance" label="Attendance below minimum weight" wire:model="risk.attendance" min="0" max="100" required />
                    <x-form.input type="number" name="risk.failed_subject" label="Failed subject in published results weight" wire:model="risk.failed_subject" min="0" max="100" required />
                    <x-form.input type="number" name="risk.fee_overdue" label="Overdue fee (> 30 days) weight" wire:model="risk.fee_overdue" min="0" max="100" required />
                    <x-form.input type="number" name="risk.pending_assignments" label="Pending overdue assignments (≥ 2) weight" wire:model="risk.pending_assignments" min="0" max="100" required />
                </div>

                <div class="grid gap-4 border-t border-slate-200 pt-4 sm:grid-cols-2 dark:border-slate-800">
                    <x-form.input type="number" name="risk.high" label="High risk threshold (≥ score)" wire:model="risk.high" min="1" max="100" required />
                    <x-form.input type="number" name="risk.medium" label="Medium risk threshold (≥ score)" wire:model="risk.medium" min="0" max="99" required />
                </div>

                <div class="flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary"
                                 wire:click="resetSection('risk')"
                                 wire:confirm="Reset risk weights and thresholds to defaults?">
                        Reset to defaults
                    </x-ui.button>
                    <x-ui.button type="submit" loading="saveRisk">Save risk settings</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @else
        <div class="space-y-4">
            <x-ui.card title="Outbound mail environment (read-only)" description="Configured in server environment variables; credentials are never displayed.">
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    @foreach ($mailSummary as $label => $val)
                        <div>
                            <dt class="text-xs font-medium uppercase text-slate-500">{{ $label }}</dt>
                            <dd class="mt-1 font-mono text-slate-900 dark:text-slate-100">{{ $val }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card title="Send test email" description="Dispatches a queued test message to verify mail transport.">
                <form wire:submit="sendTestEmail" class="flex flex-wrap items-end gap-3" novalidate>
                    <div class="w-80">
                        <x-form.input type="email" name="testEmail" label="Recipient email" wire:model="testEmail" required />
                    </div>
                    <x-ui.button type="submit" loading="sendTestEmail">Send test email</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    @endif
</div>
