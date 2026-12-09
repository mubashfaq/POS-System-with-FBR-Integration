@extends('backend.master')

@section('title', 'All Subscriptions')

@section('content')

    <style>
        /* Filter bar — compact, right aligned, one row */
        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
            justify-content: flex-end;
            align-items: center;
            margin-bottom: 1rem;
        }

        .filter-bar .form-control {
            width: auto;
            min-width: 160px;
        }

        /* ✅ Constrain business name column so long names wrap */
        #subscriptions-table td.business-cell {
            max-width: 200px;
            white-space: normal !important;
            word-break: break-word;
            overflow-wrap: anywhere;
            line-height: 1.3;
        }

        #subscriptions-table td.business-cell .fw-semibold {
            display: block;
        }
    </style>

    <div class="card">
        <div class="mt-n5 mb-3 d-flex justify-content-end">
            <div class="filter-bar">
                <select id="filter-status" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}">{{ ucfirst($status) }}</option>
                    @endforeach
                </select>

                <select id="filter-plan" class="form-control form-control-sm">
                    <option value="">All Plans</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                    @endforeach
                </select>

                <button id="btn-reset-filters" class="btn action-button btn-sm btn-default">Reset</button>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table id="subscriptions-table" class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Business</th>
                            <th>Plan</th>
                            <th>Status</th>
                            <th>Period</th>
                            <th>Created</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        $(function() {
            var table = $('#subscriptions-table').DataTable({
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ route('backend.admin.subscription.list') }}",
                    data: function(d) {
                        d.status = $('#filter-status').val();
                        d.plan_id = $('#filter-plan').val();
                    }
                },
                columns: [{
                        data: 'DT_RowIndex',
                        name: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        width: '50px'
                    },
                    {
                        data: 'business',
                        name: 'business',
                        className: 'business-cell' // ✅ applies max-width + wrapping
                    },
                    {
                        data: 'plan',
                        name: 'plan'
                    },
                    {
                        data: 'status',
                        name: 'status'
                    },
                    {
                        data: 'period',
                        name: 'period',
                        orderable: false
                    },
                    {
                        data: 'created_at',
                        name: 'created_at'
                    },
                    {
                        data: 'action',
                        name: 'action',
                        orderable: false,
                        searchable: false,
                        width: '110px'
                    },
                ],
                order: [
                    [5, 'desc']
                ],
                pageLength: 25,
                responsive: true,
                autoWidth: false,
            });

            $('#filter-status, #filter-plan').on('change', function() {
                table.ajax.reload();
            });

            $('#btn-reset-filters').on('click', function() {
                $('#filter-status').val('');
                $('#filter-plan').val('');
                table.ajax.reload();
            });
        });
    </script>
@endpush
