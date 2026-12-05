<div>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <p class="text-muted small mb-0">
            Manage workspace preferences, timezone, account security, and active API configurations.
        </p>
    </div>

    @if($feedbackMessage)
        <div class="alert alert-{{ $feedbackType }} alert-dismissible fade show mb-3 py-2 d-flex align-items-center" role="alert">
            <i class="bi bi-check-circle-fill me-2" aria-hidden="true"></i>
            <div>{{ $feedbackMessage }}</div>
            <button type="button" class="btn-close py-2" wire:click="$set('feedbackMessage', null)" aria-label="Close"></button>
        </div>
    @endif

    <div class="row g-3">
        <!-- Left Column: Workspace & Account -->
        <div class="col-lg-7 d-flex flex-column gap-3">
            <!-- Workspace Details -->
            <div class="card border shadow-sm mb-0">
                <div class="card-header bg-white py-2 px-3">
                    <h2 class="h6 fw-bold mb-0 text-dark">Workspace General</h2>
                </div>
                <form wire:submit="saveWorkspace">
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="wsNameInput" class="form-label small fw-semibold text-dark">Workspace Name</label>
                                <input id="wsNameInput" type="text" wire:model="workspaceName" class="form-control form-control-sm" required>
                                @error('workspaceName') <span class="text-danger small">{{ $message }}</span> @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="wsTimezoneSelect" class="form-label small fw-semibold text-dark">Default Timezone</label>
                                <select id="wsTimezoneSelect" wire:model="timezone" class="form-select form-select-sm">
                                    @foreach($timezones as $tzValue => $tzLabel)
                                        <option value="{{ $tzValue }}">{{ $tzLabel }}</option>
                                    @endforeach
                                </select>
                                @error('timezone') <span class="text-danger small">{{ $message }}</span> @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="wsColorInput" class="form-label small fw-semibold text-dark">Report Accent Color</label>
                                <div class="d-flex align-items-center gap-2">
                                    <input id="wsColorInput" type="color" wire:model="brandColor" class="form-control form-control-color form-control-sm" style="width: 44px;">
                                    <input type="text" wire:model="brandColor" class="form-control form-control-sm" aria-label="Brand color hex">
                                </div>
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-check form-switch mb-1">
                                    <input class="form-check-input" type="checkbox" id="approvalDefaultSwitch" wire:model="requireApprovalDefault">
                                    <label class="form-check-label small text-dark" for="approvalDefaultSwitch">
                                        Require manager approval by default
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer bg-light py-2 px-3 d-flex justify-content-end">
                        <button type="submit" class="btn btn-sm btn-dark rounded-pill px-3 fw-semibold">
                            Save Workspace
                        </button>
                    </div>
                </form>
            </div>

            <!-- My Account Profile -->
            <div class="card border shadow-sm mb-0">
                <div class="card-header bg-white py-2 px-3">
                    <h2 class="h6 fw-bold mb-0 text-dark">Account Profile</h2>
                </div>
                <form wire:submit="saveProfile">
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="userNameInput" class="form-label small fw-semibold text-dark">Full Name</label>
                                <input id="userNameInput" type="text" wire:model="userName" class="form-control form-control-sm" required>
                                @error('userName') <span class="text-danger small">{{ $message }}</span> @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="userEmailInput" class="form-label small fw-semibold text-dark">Email Address</label>
                                <input id="userEmailInput" type="email" wire:model="userEmail" class="form-control form-control-sm" required>
                                @error('userEmail') <span class="text-danger small">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    </div>
                    <div class="card-footer bg-light py-2 px-3 d-flex justify-content-end">
                        <button type="submit" class="btn btn-sm btn-dark rounded-pill px-3 fw-semibold">
                            Update Profile
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Column: Security & Integration Health -->
        <div class="col-lg-5 d-flex flex-column gap-3">
            <!-- Password Update -->
            <div class="card border shadow-sm mb-0">
                <div class="card-header bg-white py-2 px-3">
                    <h2 class="h6 fw-bold mb-0 text-dark">Change Password</h2>
                </div>
                <form wire:submit="updatePassword">
                    <div class="card-body p-3">
                        <div class="mb-2">
                            <label for="currPass" class="form-label small fw-semibold text-dark">Current Password</label>
                            <input id="currPass" type="password" wire:model="currentPassword" class="form-control form-control-sm" autocomplete="current-password" required>
                            @error('currentPassword') <span class="text-danger small">{{ $message }}</span> @enderror
                        </div>
                        <div class="mb-2">
                            <label for="newPass" class="form-label small fw-semibold text-dark">New Password</label>
                            <input id="newPass" type="password" wire:model="newPassword" class="form-control form-control-sm" autocomplete="new-password" required>
                            @error('newPassword') <span class="text-danger small">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label for="confirmPass" class="form-label small fw-semibold text-dark">Confirm New Password</label>
                            <input id="confirmPass" type="password" wire:model="newPasswordConfirmation" class="form-control form-control-sm" autocomplete="new-password" required>
                        </div>
                    </div>
                    <div class="card-footer bg-light py-2 px-3 d-flex justify-content-end">
                        <button type="submit" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-semibold">
                            Update Password
                        </button>
                    </div>
                </form>
            </div>

            <!-- Platform API Configuration Health -->
            <div class="card border shadow-sm mb-0">
                <div class="card-header bg-white py-2 px-3 d-flex align-items-center justify-content-between">
                    <h2 class="h6 fw-bold mb-0 text-dark">Integration Credentials Status</h2>
                    <a href="{{ route('social-accounts.index') }}" wire:navigate class="small fw-semibold text-primary text-decoration-none">Channels &rarr;</a>
                </div>
                <div class="list-group list-group-flush">
                    @foreach($integrations as $item)
                        <div class="list-group-item px-3 py-2 d-flex align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                                <div class="min-w-0">
                                    <div class="small fw-semibold text-dark text-truncate">{{ $item['name'] }}</div>
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $item['mode'] }}</div>
                                </div>
                            </div>
                            <span class="badge {{ $item['configured'] ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' }} rounded-pill flex-shrink-0" style="font-size: 0.7rem;">
                                {{ $item['configured'] ? 'Configured' : 'Missing Key' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>

