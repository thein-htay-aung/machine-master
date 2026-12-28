@extends('layouts.app')

@section('content')
    <style>
        .repair-index-table tbody td {
            padding-top: 0.375rem;
            padding-bottom: 0.375rem;
        }
    </style>

    <div class="container px-2 px-md-3">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center gap-2">
                <h5 class="my-2">Machine Repairs</h5>
                @if(auth()->user()->canEditRecords())
                    <a href="{{ route('repairs.create', $listQuery) }}" class="btn btn-sm btn-light">+ Add Repair</a>
                @endif
            </div>
            <div class="card-body p-2 p-md-3">
                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <form method="GET" action="{{ route('repairs.index') }}" class="row gx-3 gy-3 align-items-end mb-3">
                    <div class="col-6 col-lg-2">
                        <label for="plant" class="form-label">Plant</label>
                        <select id="plant" name="plant_id" class="form-select">
                            @if($plants->count() > 1)<option value="">All plants</option>@endif
                            @foreach($plants as $option)
                                <option value="{{ $option->id }}" @selected($plant == $option->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label for="machine_name" class="form-label">Machine name</label>
                        <input id="machine_name" type="text" name="machine_name" value="{{ request('machine_name') }}" class="form-control" placeholder="Machine name" maxlength="255">
                    </div>
                    <div class="col-6 col-lg-2">
                        <label for="status" class="form-label">Status</label>
                        <select id="status" name="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach(['open' => 'Open', 'in_progress' => 'In progress', 'completed' => 'Completed'] as $value => $label)
                                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label for="date_from" class="form-label">Repair date from</label>
                        <input id="date_from" type="date" name="date_from" value="{{ request('date_from') }}" class="form-control w-100" style="min-width: 0;">
                    </div>
                    <div class="col-6 col-lg-2">
                        <label for="date_to" class="form-label">Repair date to</label>
                        <input id="date_to" type="date" name="date_to" value="{{ request('date_to') }}" class="form-control w-100" style="min-width: 0;">
                    </div>
                    <div class="col-12 col-lg-2">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                            <a href="{{ route('repairs.index') }}" class="btn btn-secondary flex-grow-1">Cancel</a>
                        </div>
                    </div>
                </form>
                <div class="d-md-none">
                    @forelse($repairs as $repair)
                        <div class="border rounded p-3 mb-2">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-semibold text-break">{{ $repair->repair_no }}</div>
                                    <div class="small text-muted">{{ $repair->repair_date }} &nbsp; | &nbsp; {{ $repair->plant_name }}</div>
                                </div>
                                @include('repairs.status-badge', ['status' => $repair->status])
                            </div>
                            <div class="mt-2 text-break">{{ $repair->machine_name }}</div>
                            <div class="small text-muted text-break">{{ $repair->control_no }}</div>
                            <div class="small mt-2 text-break"><span class="text-muted">Problem:</span> {{ \Illuminate\Support\Str::limit($repair->problem, 80) }}</div>
                            <div class="border-top mt-2 pt-2">
                                <a href="{{ route('repairs.show', ['repair' => $repair->id] + $listQuery) }}" class="btn btn-sm p-2 border-0 bg-transparent text-info" title="Detail" aria-label="View repair {{ $repair->repair_no }}">
                                    <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                                </a>
                            </div>
                        </div>
                    @empty
                        <div class="text-center text-muted py-3">No repairs found.</div>
                    @endforelse
                </div>
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-sm table-bordered table-hover align-middle repair-index-table">
                        <thead class="table-success">
                            <tr>
                                <th>Repair No.</th>
                                <th>Repair Date</th>
                                <th class="text-center">Plant</th>
                                <th>Machine</th>
                                <th>Problem</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($repairs as $repair)
                                <tr>
                                    <td class="text-nowrap">{{ $repair->repair_no }}</td>
                                    <td class="text-nowrap">{{ $repair->repair_date }}</td>
                                    <td class="text-center">{{ $repair->plant_name }}</td>
                                    <td>{{ $repair->machine_name }} ({{ $repair->control_no }})</td>
                                    <td>{{ \Illuminate\Support\Str::limit($repair->problem, 80) }}</td>
                                    <td class="text-nowrap text-center">@include('repairs.status-badge', ['status' => $repair->status])</td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('repairs.show', ['repair' => $repair->id] + $listQuery) }}" class="btn btn-sm p-0 border-0 bg-transparent text-info" title="Detail" aria-label="View repair {{ $repair->repair_no }}">
                                            <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted">No repairs found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $repairs->links() }}
            </div>
        </div>
    </div>
@endsection
