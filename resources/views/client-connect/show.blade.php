<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Connect Social Accounts — {{ $workspace->name }} | SocialHubPost</title>

    <!-- Google Fonts (Inter) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    @vite(['resources/css/app.scss', 'resources/js/app.js'])
</head>
<body class="bg-light py-4 py-md-5 px-2" style="min-height: 100dvh;">
    <div class="container px-2 px-sm-3" style="max-width: 680px;">
        
        <!-- Header Brand & Workspace -->
        <div class="text-center mb-4">
            <div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-3 p-3 shadow-sm mb-3">
                <i class="bi bi-send-fill fs-3"></i>
            </div>
            <h3 class="fw-bold text-dark mb-1">SocialHub<span class="text-primary">Post</span> Client Connect</h3>
            <div class="d-inline-flex align-items-center gap-2 mt-2 px-3 py-1 bg-white border rounded-pill shadow-xs">
                <i class="bi bi-building text-primary small"></i>
                <span class="small fw-semibold text-dark">Workspace: {{ $workspace->name }}</span>
            </div>
        </div>

        @if(session('error'))
            <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center gap-2 mb-4">
                <i class="bi bi-exclamation-triangle-fill fs-5 text-danger flex-shrink-0"></i>
                <div>{{ session('error') }}</div>
            </div>
        @endif

        @if(session('success'))
            <div class="alert alert-success border-0 shadow-sm d-flex align-items-center gap-2 mb-4">
                <i class="bi bi-check-circle-fill fs-5 text-success flex-shrink-0"></i>
                <div>{{ session('success') }}</div>
            </div>
        @endif

        <!-- Invitation Notice Card -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4 text-center">
                <h5 class="fw-bold text-dark mb-2">Connect Your Official Social Media Pages</h5>
                <p class="text-muted small mb-3">
                    Your agency manager <strong>{{ $workspace->owner?->name ?? 'Agency Team' }}</strong> is requesting access to connect your official social accounts so they can schedule, publish, and manage social media content for <strong>{{ $workspace->name }}</strong>.
                </p>
                <div class="p-3 bg-light rounded-3 d-inline-flex align-items-center gap-2 text-start text-muted small border">
                    <i class="bi bi-shield-check text-success fs-4"></i>
                    <div>
                        <strong class="text-dark d-block">100% Privacy & Security Guaranteed</strong>
                        <span>We use official OAuth 2.0 authorization. SocialHubPost never sees, asks for, or stores your passwords.</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Available Connect Options -->
        <h6 class="fw-bold text-uppercase text-muted small mb-3 px-1">Choose a Platform to Connect</h6>

        <div class="row g-3 mb-4">
            <!-- Facebook & Instagram -->
            <div class="col-12">
                <div class="card border shadow-xs hover-shadow transition">
                    <div class="card-body p-3 p-sm-4">
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <div class="d-flex align-items-center justify-content-center bg-primary text-white rounded-3 flex-shrink-0" style="width: 48px; height: 48px;">
                                    <i class="bi bi-facebook fs-4"></i>
                                </div>
                                <div class="min-w-0">
                                    <h6 class="fw-bold text-dark mb-1">Facebook Pages &amp; Instagram</h6>
                                    <p class="text-muted small mb-0">Connect Facebook Pages, Reels, and linked Instagram Business accounts.</p>
                                </div>
                            </div>
                            <a href="{{ route('client-connect.oauth', ['uuid' => $workspace->uuid, 'platform' => 'facebook']) }}" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 px-3 w-100 w-sm-auto flex-shrink-0">
                                <i class="bi bi-plug-fill"></i>
                                <span>Connect Facebook & IG</span>
                            </a>
                        </div>

                        <div class="border-top mt-3 pt-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span class="text-muted" style="font-size: 0.76rem;">Want to connect a <strong>Facebook Group</strong> or <strong>Personal Profile</strong> instead?</span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" onclick="document.getElementById('assistedFbForm').classList.toggle('d-none');">
                                <i class="bi bi-people-fill me-1"></i>Add FB Group / Profile Link
                            </button>
                        </div>

                        <form id="assistedFbForm" method="POST" action="{{ route('client-connect.assisted-facebook', ['uuid' => $workspace->uuid]) }}" class="{{ $errors->hasAny(['subtype', 'name', 'target_url']) ? '' : 'd-none' }} mt-3 p-3 bg-light rounded-3 border">
                            @csrf
                            <div class="row g-2">
                                <div class="col-12 col-sm-4">
                                    <select name="subtype" class="form-select form-select-sm" required>
                                        <option value="group" {{ old('subtype') === 'group' ? 'selected' : '' }}>Facebook Group</option>
                                        <option value="profile" {{ old('subtype') === 'profile' ? 'selected' : '' }}>Personal Profile</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-8">
                                    <input type="text" name="name" value="{{ old('name') }}" class="form-control form-control-sm @error('name') is-invalid @enderror" placeholder="Group or Profile Name (e.g. Delhi Business Network)" required>
                                    @error('name') <div class="invalid-feedback small">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12">
                                    <input type="url" name="target_url" value="{{ old('target_url') }}" class="form-control form-control-sm @error('target_url') is-invalid @enderror" placeholder="https://www.facebook.com/groups/yourgroup" required>
                                    @error('target_url') <div class="invalid-feedback small">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12 text-end">
                                    <button type="submit" class="btn btn-dark btn-sm rounded-pill px-3">Save for 1-Click Share</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            @if (!empty(config('services.instagram.client_id')) && !empty(config('services.instagram.client_secret')))
                <!-- Direct Instagram Login (No Facebook Page Required) -->
                <div class="col-12">
                    <div class="card border shadow-xs hover-shadow transition">
                        <div class="card-body p-3 p-sm-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <div class="d-flex align-items-center justify-content-center text-white rounded-3 flex-shrink-0" style="width: 48px; height: 48px; background: linear-gradient(135deg, #f58529, #dd2a7b, #8134af);">
                                    <i class="bi bi-instagram fs-4"></i>
                                </div>
                                <div class="min-w-0">
                                    <h6 class="fw-bold text-dark mb-1">Instagram Direct Connect</h6>
                                    <p class="text-muted small mb-0">Connect your Instagram Business or Creator account directly without needing a Facebook Page.</p>
                                </div>
                            </div>
                            <a href="{{ route('client-connect.oauth', ['uuid' => $workspace->uuid, 'platform' => 'instagram']) }}" class="btn btn-outline-danger d-inline-flex align-items-center justify-content-center gap-2 px-3 w-100 w-sm-auto flex-shrink-0">
                                <i class="bi bi-plug-fill"></i>
                                <span>Connect Instagram</span>
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            <!-- LinkedIn -->
            <div class="col-12">
                <div class="card border shadow-xs hover-shadow transition">
                    <div class="card-body p-3 p-sm-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <div class="d-flex align-items-center justify-content-center text-white rounded-3 flex-shrink-0" style="width: 48px; height: 48px; background-color: #0077b5;">
                                <i class="bi bi-linkedin fs-4"></i>
                            </div>
                            <div class="min-w-0">
                                <h6 class="fw-bold text-dark mb-1">LinkedIn Company Pages & Profiles</h6>
                                <p class="text-muted small mb-0">Publish professional articles, image posts, and company updates.</p>
                            </div>
                        </div>
                        <a href="{{ route('client-connect.oauth', ['uuid' => $workspace->uuid, 'platform' => 'linkedin']) }}" class="btn btn-outline-primary d-inline-flex align-items-center justify-content-center gap-2 px-3 w-100 w-sm-auto flex-shrink-0">
                            <i class="bi bi-plug-fill"></i>
                            <span>Connect LinkedIn</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- YouTube -->
            <div class="col-12">
                <div class="card border shadow-xs hover-shadow transition">
                    <div class="card-body p-3 p-sm-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <div class="d-flex align-items-center justify-content-center bg-danger text-white rounded-3 flex-shrink-0" style="width: 48px; height: 48px;">
                                <i class="bi bi-youtube fs-4"></i>
                            </div>
                            <div class="min-w-0">
                                <h6 class="fw-bold text-dark mb-1">YouTube Channel</h6>
                                <p class="text-muted small mb-0">Direct video and Shorts publishing to your official brand channel.</p>
                            </div>
                        </div>
                        <a href="{{ route('client-connect.oauth', ['uuid' => $workspace->uuid, 'platform' => 'youtube']) }}" class="btn btn-outline-danger d-inline-flex align-items-center justify-content-center gap-2 px-3 w-100 w-sm-auto flex-shrink-0">
                            <i class="bi bi-plug-fill"></i>
                            <span>Connect YouTube</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Pinterest -->
            <div class="col-12">
                <div class="card border shadow-xs hover-shadow transition">
                    <div class="card-body p-3 p-sm-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <div class="d-flex align-items-center justify-content-center bg-danger text-white rounded-3 flex-shrink-0" style="width: 48px; height: 48px;">
                                <i class="bi bi-pin-angle-fill fs-4"></i>
                            </div>
                            <div class="min-w-0">
                                <h6 class="fw-bold text-dark mb-1">Pinterest Business &amp; Boards</h6>
                                <p class="text-muted small mb-0">Pin images, videos, and destination links directly to your boards.</p>
                            </div>
                        </div>
                        <a href="{{ route('client-connect.oauth', ['uuid' => $workspace->uuid, 'platform' => 'pinterest']) }}" class="btn btn-outline-danger d-inline-flex align-items-center justify-content-center gap-2 px-3 w-100 w-sm-auto flex-shrink-0">
                            <i class="bi bi-plug-fill"></i>
                            <span>Connect Pinterest</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Google Business Profile -->
            <div class="col-12">
                <div class="card border shadow-xs hover-shadow transition">
                    <div class="card-body p-3 p-sm-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <div class="d-flex align-items-center justify-content-center bg-success text-white rounded-3 flex-shrink-0" style="width: 48px; height: 48px;">
                                <i class="bi bi-google fs-4"></i>
                            </div>
                            <div class="min-w-0">
                                <h6 class="fw-bold text-dark mb-1">Google Business Profile</h6>
                                <p class="text-muted small mb-0">Publish local updates, photos, offers, and CTA links to Google Search &amp; Maps.</p>
                            </div>
                        </div>
                        <a href="{{ route('client-connect.oauth', ['uuid' => $workspace->uuid, 'platform' => 'google_business']) }}" class="btn btn-outline-success d-inline-flex align-items-center justify-content-center gap-2 px-3 w-100 w-sm-auto flex-shrink-0">
                            <i class="bi bi-plug-fill"></i>
                            <span>Connect Google Business</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Currently Active Profiles (if any) -->
        @if ($connectedProfiles->count() > 0)
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-check2-circle text-success me-2"></i>Currently Connected Accounts ({{ $connectedProfiles->count() }})
                    </h6>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        @foreach ($connectedProfiles as $prof)
                            <li class="list-group-item d-flex align-items-center justify-content-between p-3">
                                <div class="d-flex align-items-center gap-3">
                                    @if ($prof->avatar_url)
                                        <img src="{{ $prof->avatar_url }}" alt="{{ $prof->name }}" class="rounded-circle border" style="width: 40px; height: 40px; object-fit: cover;" onerror="this.classList.add('d-none'); if (this.nextElementSibling) { this.nextElementSibling.classList.remove('d-none'); this.nextElementSibling.classList.add('d-flex'); }">
                                        <div class="rounded-circle bg-light border d-none align-items-center justify-content-center text-dark" style="width: 40px; height: 40px;">
                                            <i class="bi {{ $prof->platform->icon() }}"></i>
                                        </div>
                                    @else
                                        <div class="rounded-circle bg-light border d-flex align-items-center justify-content-center text-dark" style="width: 40px; height: 40px;">
                                            <i class="bi {{ $prof->platform->icon() }}"></i>
                                        </div>
                                    @endif
                                    <div>
                                        <h6 class="fw-bold text-dark mb-0 small">{{ $prof->name }}</h6>
                                        <span class="text-muted" style="font-size: 0.75rem;">
                                            {{ ucfirst($prof->platform->value ?? $prof->platform) }} &bull; Active & Ready
                                        </span>
                                    </div>
                                </div>
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                    <i class="bi bi-check-lg me-1"></i>Connected
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <div class="text-center text-muted small mt-4">
            &copy; {{ date('Y') }} SocialHubPost Cloud. Powered by official Meta, LinkedIn & Google APIs.
        </div>
    </div>
</body>
</html>

