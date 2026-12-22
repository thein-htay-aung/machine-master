@extends('layouts.app')

@section('content')
    @php
        $partsTotal = $parts->sum(fn ($part) => $part->qty * (float) $part->price);
        $otherPartsTotal = $otherParts->sum(fn ($part) => $part->price !== null ? (float) $part->qty * (float) $part->price : 0);
        $supplierCost = (float) ($record->supplier_cost ?? 0);
        $unknownOtherPrices = $otherParts->contains(fn ($part) => $part->price === null && !$part->included_in_supplier_cost);
        $incompleteCost = $unknownOtherPrices || ($record->repair_type === 'supplier' && $record->supplier_cost === null);
    @endphp
    <div class="container px-2 px-md-3">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="my-2 text-break">Repair {{ $record->repair_no }}</h5>
                <a href="{{ route('repairs.index', $listQuery) }}" class="btn btn-sm btn-light text-nowrap">&larr; Back to List</a>
            </div>
            <div class="card-body p-3 p-md-4">
                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="text-break">
                        <div class="fw-semibold">{{ $machine->name }}</div>
                        <div class="small text-muted">{{ $machine->control_no }} &nbsp; | &nbsp; {{ $plant }}</div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        @include('repairs.status-badge', ['status' => $record->status])
                        @if(auth()->user()->canEditRecords())
                            <a href="{{ route('repairs.edit', ['repair' => $record->id] + $listQuery) }}" class="btn btn-sm btn-outline-primary">Edit Repair</a>
                        @endif
                    </div>
                </div>

                <section class="border rounded p-3 p-md-4 mb-3">
                    <h6 class="mb-3">Repair details</h6>
                    <div class="row g-3">
                        <div class="col-6 col-md-3">
                            <span class="small text-muted d-block">Problem found date</span>
                            {{ $record->problem_found_date ?: '-' }}
                        </div>
                        <div class="col-6 col-md-3">
                            <span class="small text-muted d-block">Repair date</span>
                            {{ $record->repair_date }}
                        </div>
                        <div class="col-6 col-md-3">
                            <span class="small text-muted d-block">Completion date</span>
                            {{ $record->completed_date ?: '-' }}
                        </div>
                        <div class="col-6 col-md-3">
                            <span class="small text-muted d-block">Machine condition</span>
                            {{ match ($record->machine_condition) { 'stopped' => 'Stopped', 'abnormal' => 'Running abnormally', 'normal' => 'Operating normally', default => '-' } }}
                        </div>
                    </div>
                </section>

                <section class="border rounded p-3 p-md-4 mb-3">
                    <h6 class="mb-3">Problem and work</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <span class="small text-muted d-block">Problem</span>
                            <div class="text-break" style="white-space: pre-line">{{ $record->problem }}</div>
                        </div>
                        <div class="col-md-6">
                            <span class="small text-muted d-block">Cause</span>
                            <div class="text-break" style="white-space: pre-line">{{ $record->cause ?: '-' }}</div>
                        </div>
                        <div class="col-md-6">
                            <span class="small text-muted d-block">Work performed</span>
                            <div class="text-break" style="white-space: pre-line">{{ $record->work_performed ?: '-' }}</div>
                        </div>
                        <div class="col-md-6">
                            <span class="small text-muted d-block">Repair result</span>
                            <div class="text-break" style="white-space: pre-line">{{ $record->repair_result ?: '-' }}</div>
                        </div>
                    </div>
                </section>

                <section class="border rounded p-3 p-md-4 mb-3">
                    <h6 class="mb-3">Repair team</h6>
                    <div class="row g-3">
                        <div class="col-6 col-md-3">
                            <span class="small text-muted d-block">Repaired by</span>
                            {{ $record->repair_type === 'supplier' ? 'Supplier' : 'Internal team' }}
                        </div>
                        <div class="col-6 col-md-3 text-break">
                            <span class="small text-muted d-block">Person or team</span>
                            {{ $record->repaired_by ?: '-' }}
                        </div>
                        @if($record->repair_type === 'supplier')
                            <div class="col-6 col-md-3 text-break">
                                <span class="small text-muted d-block">Supplier</span>
                                {{ $record->supplier_name }}
                            </div>
                            <div class="col-6 col-md-3 text-break">
                                <span class="small text-muted d-block">Invoice / reference</span>
                                {{ $record->invoice_reference ?: '-' }}
                            </div>
                        @endif
                        <div class="col-12">
                            <span class="small text-muted d-block">Remarks</span>
                            <div class="text-break" style="white-space: pre-line">{{ $record->remarks ?: '-' }}</div>
                        </div>
                    </div>
                </section>

                <section class="border rounded p-3 p-md-4 mb-3">
                    <h6 class="mb-3">Parts used</h6>
                    <div class="d-md-none">
                        @forelse($parts as $part)
                            <div class="border rounded p-2 mb-2">
                                <div class="fw-semibold text-break">{{ $part->name }}{{ $part->model ? ' - '.$part->model : '' }}</div>
                                <div class="row g-2 small mt-1">
                                    <div class="col-6"><span class="text-muted d-block">Quantity</span>{{ $part->qty }} {{ $part->unit }}</div>
                                    <div class="col-6"><span class="text-muted d-block">Unit price at first use</span>{{ number_format((float) $part->price, 2) }}</div>
                                    <div class="col-6"><span class="text-muted d-block">Amount</span>{{ number_format($part->qty * (float) $part->price, 2) }}</div>
                                    <div class="col-12 text-break"><span class="text-muted d-block">Remark</span>{{ $part->remark ?: '-' }}</div>
                                </div>
                            </div>
                        @empty
                            <p class="small text-muted mb-0">No parts used.</p>
                        @endforelse
                    </div>
                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-success">
                                <tr>
                                    <th>Part</th>
                                    <th>Quantity</th>
                                    <th>Unit price at first use</th>
                                    <th>Amount</th>
                                    <th>Remark</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($parts as $part)
                                    <tr>
                                        <td>{{ $part->name }}{{ $part->model ? ' - '.$part->model : '' }}</td>
                                        <td class="text-nowrap">{{ $part->qty }} {{ $part->unit }}</td>
                                        <td class="text-nowrap">{{ number_format((float) $part->price, 2) }}</td>
                                        <td class="text-nowrap">{{ number_format($part->qty * (float) $part->price, 2) }}</td>
                                        <td>{{ $part->remark ?: '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted">No parts used.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="border rounded p-3 p-md-4 mb-3">
                    <h6 class="mb-3">Other parts used</h6>
                    <div class="d-md-none">
                        @forelse($otherParts as $part)
                            <div class="border rounded p-2 mb-2">
                                <div class="fw-semibold text-break">{{ $part->name }}</div>
                                <div class="row g-2 small mt-1">
                                    <div class="col-6"><span class="text-muted d-block">Quantity</span>{{ rtrim(rtrim(number_format((float) $part->qty, 2, '.', ','), '0'), '.') }} {{ $part->unit }}</div>
                                    <div class="col-6 text-break"><span class="text-muted d-block">Unit price</span>{{ $part->included_in_supplier_cost ? 'Included in supplier cost' : ($part->price !== null ? number_format((float) $part->price, 2) : 'Unknown') }}</div>
                                    <div class="col-6"><span class="text-muted d-block">Amount</span>{{ $part->price !== null ? number_format((float) $part->qty * (float) $part->price, 2) : '-' }}</div>
                                    <div class="col-12 text-break"><span class="text-muted d-block">Remark</span>{{ $part->remark ?: '-' }}</div>
                                </div>
                            </div>
                        @empty
                            <p class="small text-muted mb-0">No other parts used.</p>
                        @endforelse
                    </div>
                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-success">
                                <tr>
                                    <th>Part</th>
                                    <th>Quantity</th>
                                    <th>Unit price</th>
                                    <th>Amount</th>
                                    <th>Remark</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($otherParts as $part)
                                    <tr>
                                        <td>{{ $part->name }}</td>
                                        <td class="text-nowrap">{{ rtrim(rtrim(number_format((float) $part->qty, 2, '.', ','), '0'), '.') }} {{ $part->unit }}</td>
                                        <td>{{ $part->included_in_supplier_cost ? 'Included in supplier cost' : ($part->price !== null ? number_format((float) $part->price, 2) : 'Unknown') }}</td>
                                        <td class="text-nowrap">{{ $part->price !== null ? number_format((float) $part->qty * (float) $part->price, 2) : '-' }}</td>
                                        <td>{{ $part->remark ?: '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted">No other parts used.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="border rounded p-3 p-md-4 mb-3">
                    <h6 class="mb-3">Repair cost</h6>
                    <div class="row g-3">
                        <div class="col-6 col-lg-3">
                            <span class="small text-muted d-block">Stock parts cost</span>
                            {{ number_format($partsTotal, 2) }}
                        </div>
                        <div class="col-6 col-lg-3">
                            <span class="small text-muted d-block">Other parts cost</span>
                            {{ number_format($otherPartsTotal, 2) }}{{ $unknownOtherPrices ? ' (incomplete)' : '' }}
                        </div>
                        <div class="col-6 col-lg-3">
                            <span class="small text-muted d-block">Supplier cost</span>
                            {{ $record->supplier_cost !== null ? number_format($supplierCost, 2) : '-' }}
                        </div>
                        <div class="col-6 col-lg-3">
                            <span class="small text-muted d-block">Total repair cost</span>
                            <strong>{{ number_format($partsTotal + $otherPartsTotal + $supplierCost, 2) }}{{ $incompleteCost ? ' (incomplete)' : '' }}</strong>
                        </div>
                    </div>
                </section>

                <div class="small text-muted text-break">
                    <div>Created: {{ $record->created_at }} by {{ $createdBy ?? 'User unavailable' }}</div>
                    <div>Last saved: {{ $record->updated_at }} by {{ $updatedBy ?? 'User unavailable' }}</div>
                </div>
            </div>
        </div>
    </div>
@endsection
