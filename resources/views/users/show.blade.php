@extends('layouts.app')

@section('content')
    @php
        $roleName = match ($user->role?->name) {
            'superadmin' => 'Super Admin',
            'monitoring_viewer' => 'Monitoring Viewer',
            null => 'Not assigned',
            default => ucfirst($user->role->name),
        };
        $initials = collect(preg_split('/\s+/u', trim($user->name), -1, PREG_SPLIT_NO_EMPTY))->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
    @endphp

    <style>
        .user-profile { max-width: 1100px; }
        .user-profile-back { color: #475569; text-decoration: none; font-weight: 600; font-size: .9rem; }
        .user-profile-back:hover { color: #0369a1; }
        .user-profile-hero { background: linear-gradient(120deg, #0f2940, #155e75); border-radius: 1.25rem; color: white; overflow: hidden; position: relative; }
        .user-profile-hero::after { content: ''; position: absolute; width: 15rem; height: 15rem; border: 2rem solid rgba(255,255,255,.06); border-radius: 50%; right: -4rem; top: -7rem; pointer-events: none; }
        .user-profile-avatar { width: 4.5rem; height: 4.5rem; border-radius: 1rem; display: flex; align-items: center; justify-content: center; flex-shrink: 0; background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.25); font-size: 1.5rem; font-weight: 700; }
        .user-profile-status { display: inline-flex; align-items: center; gap: .4rem; padding: .3rem .65rem; border-radius: 99rem; font-size: .75rem; font-weight: 600; background: rgba(255,255,255,.14); }
        .user-profile-status-dot { width: .45rem; height: .45rem; border-radius: 50%; background: #86efac; }
        .user-profile-status-dot.disabled { background: #fca5a5; }
        .user-profile-card { border: 1px solid #e2e8f0; border-radius: 1rem; box-shadow: 0 .35rem 1.2rem rgba(15,23,42,.05); }
        .user-profile-icon { width: 2.5rem; height: 2.5rem; border-radius: .7rem; display: flex; align-items: center; justify-content: center; flex-shrink: 0; color: #0284c7; background: #e0f2fe; }
        .user-profile-label { color: #64748b; font-size: .78rem; margin-bottom: .2rem; }
        .user-profile-detail { min-width: 0; overflow-wrap: anywhere; }
        .user-profile-action { position: relative; z-index: 1; }
    </style>

    <div class="container-fluid user-profile px-2 px-sm-3 py-3">
        <a href="{{ route('users.index') }}" class="user-profile-back">
            <i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Back to users
        </a>

        @if (session('success'))
            <div class="alert alert-success mt-3" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger mt-3" role="alert">{{ session('error') }}</div>
        @endif

        <section class="user-profile-hero p-4 p-md-5 mt-3 mb-4" aria-labelledby="profile-name">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-4">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <div class="user-profile-avatar" aria-hidden="true">{{ $initials }}</div>
                    <div class="user-profile-detail">
                        <div class="small text-uppercase text-white-50 fw-semibold mb-1">User profile</div>
                        <h1 id="profile-name" class="h3 fw-semibold mb-1">{{ $user->name }}</h1>
                        <div class="text-white-50">{{ $roleName }}</div>
                    </div>
                </div>
                <div class="user-profile-action d-flex flex-wrap align-items-center gap-2">
                    <span class="user-profile-status">
                        <span class="user-profile-status-dot {{ $user->isEnabled() ? '' : 'disabled' }}"></span>
                        {{ $user->isEnabled() ? 'Enabled' : 'Disabled' }}
                    </span>
                    <a href="{{ route('users.edit', $user) }}" class="btn btn-warning btn-sm">
                        <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit user
                    </a>
                </div>
            </div>
        </section>

        <div class="row g-3">
            <div class="col-12 col-lg-8">
                <section class="card user-profile-card h-100"><div class="card-body p-4">
                    <h2 class="h5 mb-1">Account information</h2>
                    <p class="small text-secondary mb-4">Contact and organizational details.</p>
                    <div class="row g-4">
                        <div class="col-sm-6">
                            <div class="d-flex gap-3">
                                <span class="user-profile-icon">
                                    <i class="bi bi-envelope" aria-hidden="true"></i>
                                </span>
                                <div class="user-profile-detail">
                                    <div class="user-profile-label">Email address</div>
                                    <div class="fw-semibold">{{ $user->email }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="d-flex gap-3">
                                <span class="user-profile-icon">
                                    <i class="bi bi-shield-check" aria-hidden="true"></i>
                                </span>
                                <div class="user-profile-detail">
                                    <div class="user-profile-label">Role</div>
                                    <div class="fw-semibold">{{ $roleName }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="d-flex gap-3">
                                <span class="user-profile-icon">
                                    <i class="bi bi-diagram-3" aria-hidden="true"></i>
                                </span>
                                <div class="user-profile-detail">
                                    <div class="user-profile-label">Department</div>
                                    <div class="fw-semibold">{{ $user->department?->name ?? 'Not assigned' }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="d-flex gap-3">
                                <span class="user-profile-icon">
                                    <i class="bi bi-building" aria-hidden="true"></i>
                                </span>
                                <div class="user-profile-detail">
                                    <div class="user-profile-label">Plant</div>
                                    <div class="fw-semibold">{{ $user->plant?->name ?? 'Not assigned' }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="d-flex gap-3">
                                <span class="user-profile-icon">
                                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                                </span>
                                <div class="user-profile-detail">
                                    <div class="user-profile-label">Account created</div>
                                    <div class="fw-semibold">{{ $user->created_at?->format('d M Y, h:i A') ?? 'Not available' }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div></section>
            </div>
            <div class="col-12 col-lg-4">
                <section class="card user-profile-card h-100">
                    <div class="card-body p-4">
                        <h2 class="h5 mb-1">Account status</h2>
                        <p class="small text-secondary mb-3">{{ $user->isEnabled() ? 'This account is enabled and can sign in.' : 'This account is disabled and cannot sign in.' }}</p>
                        @if(!$user->isSuperAdmin())
                            <form action="{{ $user->isEnabled() ? route('users.disable', $user) : route('users.enable', $user) }}" method="POST" onsubmit="return confirm('{{ $user->isEnabled() ? 'Disable' : 'Enable' }} this user?');">
                                @csrf
                                <button type="submit" class="btn {{ $user->isEnabled() ? 'btn-outline-danger' : 'btn-outline-success' }} btn-sm">
                                    <i class="bi {{ $user->isEnabled() ? 'bi-person-x' : 'bi-person-check' }} me-1" aria-hidden="true"></i>
                                    {{ $user->isEnabled() ? 'Disable account' : 'Enable account' }}
                                </button>
                            </form>
                        @endif
                    </div>
                </section>
            </div>
        </div>
    </div>
@endsection
