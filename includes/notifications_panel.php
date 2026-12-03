<?php
declare(strict_types=1);

/**
 * Render the Notification Inbox and Push Notification Settings switches.
 */
function render_notifications_panel(PDO $pdo, int $userId, string $role): void
{
    // Ensure a notification_settings row exists
    $pdo->prepare('INSERT IGNORE INTO notification_settings (user_id) VALUES (?)')->execute([$userId]);

    $stmtSettings = $pdo->prepare('SELECT * FROM notification_settings WHERE user_id = ? LIMIT 1');
    $stmtSettings->execute([$userId]);
    $prefs = $stmtSettings->fetch();

    $stmtList = $pdo->prepare(
        'SELECT * FROM notifications WHERE user_id = ? AND target_role = ? ORDER BY created_at DESC LIMIT 40'
    );
    $stmtList->execute([$userId, $role]);
    $notifications = $stmtList->fetchAll();

    $unreadCount = count(array_filter($notifications, fn($n) => (int) $n['is_read'] === 0));

    if ($role === 'employer') {
        $switches = [
            ['name' => 'new_applicant',       'label' => 'New Applicant',              'desc' => 'Alert when a job seeker applies or swipes right on your job.'],
            ['name' => 'new_match',           'label' => 'New Match',                  'desc' => 'Alert when mutual interest creates a candidate match.'],
            ['name' => 'interview_scheduled', 'label' => 'Interview Scheduled',        'desc' => 'Alert when an invitation is accepted and an interview link is ready.'],
            ['name' => 'meeting_reminders',   'label' => 'Meeting Reminders',          'desc' => 'Reminders ahead of upcoming candidate interviews.'],
            ['name' => 'pending_reminders',   'label' => 'Pending Applicant Reminders','desc' => 'Digest reminders for applicants awaiting your response.'],
        ];
    } else {
        $switches = [
            ['name' => 'relevant_jobs',       'label' => 'Relevant Job Notifications', 'desc' => 'Alert when new roles match your preferred industries.'],
            ['name' => 'new_match',           'label' => 'New Match',                  'desc' => 'Alert when an employer matches with your application.'],
            ['name' => 'new_invitation',      'label' => 'New Invitation',             'desc' => 'Alert when an employer invites you to a specific opening.'],
            ['name' => 'interview_scheduled', 'label' => 'Interview Scheduled',        'desc' => 'Alert when an interview room or schedule time is updated.'],
            ['name' => 'meeting_reminders',   'label' => 'Meeting Reminders',          'desc' => 'Reminders before scheduled Jitsi video interviews.'],
            ['name' => 'pending_reminders',   'label' => 'Pending Invitation Reminders','desc' => 'Reminders for employer invitations still awaiting your decision.'],
        ];
    }
    ?>
    <div id="notifStatusToast"></div>

    <!-- Push Notification Toggle Settings -->
    <div class="hs-card p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center pb-3 mb-3 border-bottom">
            <div>
                <h6 class="fw-bold mb-0" style="color: var(--hs-navy);">Push Notification Settings</h6>
                <p class="text-muted small mb-0">Control which alerts HireSwipe stores and displays for your account.</p>
            </div>
            <div class="form-check form-switch m-0">
                <input class="form-check-input fs-5" type="checkbox" role="switch" id="masterNotifSwitch"
                       name="master_enabled" <?= (int) $prefs['master_enabled'] === 1 ? 'checked' : '' ?>>
                <label class="form-check-label small fw-bold ms-1" for="masterNotifSwitch">Master</label>
            </div>
        </div>

        <form id="notifSettingsForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_settings">
            <!-- Hidden fields preserve opposite-role toggles when saving -->
            <?php
            $allCols = ['relevant_jobs', 'new_match', 'new_invitation', 'new_applicant', 'interview_scheduled', 'meeting_reminders', 'pending_reminders'];
            $renderedCols = array_column($switches, 'name');
            foreach (array_diff($allCols, $renderedCols) as $hiddenCol):
                if ((int) $prefs[$hiddenCol] === 1):
            ?>
                <input type="hidden" name="<?= e($hiddenCol) ?>" value="1">
            <?php
                endif;
            endforeach;
            ?>

            <div class="d-grid gap-3" id="individualNotifSwitches">
                <?php foreach ($switches as $sw): ?>
                    <div class="d-flex justify-content-between align-items-center gap-3">
                        <div>
                            <div class="fw-semibold small text-dark"><?= e($sw['label']) ?></div>
                            <div class="small text-muted"><?= e($sw['desc']) ?></div>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input notif-sub-switch"
                                   type="checkbox"
                                   role="switch"
                                   name="<?= e($sw['name']) ?>"
                                   value="1"
                                   <?= (int) $prefs[$sw['name']] === 1 ? 'checked' : '' ?>>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="mt-4 pt-3 border-top text-end">
                <button type="submit" class="btn btn-sm btn-hs-primary px-4" id="saveNotifBtn">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Save Preferences
                </button>
            </div>
        </form>
    </div>

    <!-- In-App Notification Inbox -->
    <div class="hs-card p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h6 class="fw-bold mb-0" style="color: var(--hs-navy);">
                    Recent Notifications
                    <span class="badge bg-warning text-dark rounded-pill ms-1" id="panelUnreadBadge"><?= $unreadCount ?> unread</span>
                </h6>
            </div>
            <?php if ($unreadCount > 0): ?>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" id="markAllReadBtn">
                    <i class="fa-solid fa-check-double me-1"></i> Mark All Read
                </button>
            <?php endif; ?>
        </div>

        <?php if (empty($notifications)): ?>
            <div class="text-center py-4 text-muted small">
                <i class="fa-regular fa-bell-slash fs-3 mb-2 d-block"></i>
                No notifications yet for this workspace.
            </div>
        <?php else: ?>
            <div class="list-group list-group-flush">
                <?php foreach ($notifications as $n): ?>
                    <?php $isUnread = (int) $n['is_read'] === 0; ?>
                    <div class="list-group-item px-3 py-3 rounded-3 mb-2 border notif-row <?= $isUnread ? 'bg-primary-subtle bg-opacity-25 border-primary-subtle' : 'bg-white' ?>"
                         data-id="<?= (int) $n['id'] ?>">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold small text-dark">
                                    <?php if ($isUnread): ?>
                                        <span class="badge bg-warning text-dark me-1 notif-new-pill">New</span>
                                    <?php endif; ?>
                                    <?= e($n['title']) ?>
                                </div>
                                <p class="small text-muted mb-1 mt-1"><?= e($n['message']) ?></p>
                                <span class="text-muted" style="font-size: 0.76rem;">
                                    <i class="fa-regular fa-clock me-1"></i><?= date('M j, Y • g:i A', strtotime((string) $n['created_at'])) ?>
                                </span>
                            </div>
                            <?php if ($isUnread): ?>
                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 small btn-mark-one-read" data-id="<?= (int) $n['id'] ?>">
                                    Mark read
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const endpoint = '<?= BASE_URL ?>/includes/notification_action.php';
        const csrfToken = '<?= e(csrf_token()) ?>';
        const role = '<?= e($role) ?>';
        const masterSwitch = document.getElementById('masterNotifSwitch');
        const subWrap = document.getElementById('individualNotifSwitches');
        const subSwitches = document.querySelectorAll('.notif-sub-switch');

        function showNotifAlert(msg, type = 'success') {
            const box = document.getElementById('notifStatusToast');
            box.innerHTML = `<div class="alert alert-${type} rounded-3 py-2 px-3 small mb-3">${msg}</div>`;
            setTimeout(() => { box.innerHTML = ''; }, 3000);
        }

        function syncMasterState() {
            const enabled = masterSwitch.checked;
            subWrap.style.opacity = enabled ? '1' : '0.45';
            subSwitches.forEach((el) => { el.disabled = !enabled; });
        }

        function updateBellCounters(unread) {
            const badge = document.getElementById('panelUnreadBadge');
            if (badge) badge.textContent = `${unread} unread`;
            document.querySelectorAll('.hs-notif-dot').forEach((dot) => {
                if (unread <= 0) dot.remove();
                else dot.textContent = unread > 9 ? '9+' : String(unread);
            });
        }

        masterSwitch.addEventListener('change', syncMasterState);
        syncMasterState();

        // Save Notification Settings via AJAX
        document.getElementById('notifSettingsForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('saveNotifBtn');
            btn.disabled = true;

            // Temporarily re-enable disabled inputs only if master is checked, otherwise omit them safely
            const formData = new URLSearchParams();
            formData.set('csrf_token', csrfToken);
            formData.set('action', 'save_settings');
            if (masterSwitch.checked) formData.set('master_enabled', '1');

            document.querySelectorAll('#notifSettingsForm input[type="hidden"]').forEach((h) => {
                if (!['csrf_token', 'action'].includes(h.name)) {
                    formData.set(h.name, h.value);
                }
            });
            subSwitches.forEach((sw) => {
                if (sw.checked) formData.set(sw.name, '1');
            });

            try {
                const res = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: formData.toString()
                });
                const data = await res.json();
                showNotifAlert(data.message || 'Saved.', data.success ? 'success' : 'danger');
            } catch {
                showNotifAlert('Network error while saving settings.', 'danger');
            } finally {
                btn.disabled = false;
            }
        });

        // Mark single notification read
        document.querySelectorAll('.btn-mark-one-read').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = btn.dataset.id;
                const row = btn.closest('.notif-row');
                const body = new URLSearchParams({
                    csrf_token: csrfToken,
                    action: 'mark_read',
                    notification_id: id
                });

                const res = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                });
                const data = await res.json();
                if (data.success) {
                    row.classList.remove('bg-primary-subtle', 'bg-opacity-25', 'border-primary-subtle');
                    row.classList.add('bg-white');
                    const pill = row.querySelector('.notif-new-pill');
                    if (pill) pill.remove();
                    btn.remove();
                    updateBellCounters(data.unread_count);
                }
            });
        });

        // Mark all read
        const markAllBtn = document.getElementById('markAllReadBtn');
        if (markAllBtn) {
            markAllBtn.addEventListener('click', async () => {
                markAllBtn.disabled = true;
                const body = new URLSearchParams({
                    csrf_token: csrfToken,
                    action: 'mark_all_read',
                    role: role
                });
                const res = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                });
                const data = await res.json();
                if (data.success) {
                    document.querySelectorAll('.notif-row').forEach((row) => {
                        row.classList.remove('bg-primary-subtle', 'bg-opacity-25', 'border-primary-subtle');
                        row.classList.add('bg-white');
                    });
                    document.querySelectorAll('.notif-new-pill, .btn-mark-one-read').forEach((el) => el.remove());
                    markAllBtn.remove();
                    updateBellCounters(0);
                    showNotifAlert(data.message, 'success');
                }
            });
        }
    });
    </script>
    <?php
}