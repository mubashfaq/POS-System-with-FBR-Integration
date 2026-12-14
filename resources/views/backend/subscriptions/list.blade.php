@extends('backend.master')

@section('title', 'All Subscriptions')

@section('content')

    <style>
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
                        <option value="{{ $status }}">
                            {{ $status === 'none' ? 'No subscription' : ucfirst($status) }}
                        </option>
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
                            <th>Cancellation Reason</th>
                            <th>Period</th>
                            <th>Invoices (U / R)</th>
                            <th>Payment</th>
                            <th>Created</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- Activate / assign plan --}}
    <div class="modal fade" id="activateModal" tabindex="-1">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="{{ route('backend.admin.subscription.activate') }}">
                @csrf
                <input type="hidden" name="business_id" id="act-business-id">
                <div class="modal-header">
                    <h5 class="modal-title">Activate: <span id="act-business-name"></span></h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <label>Plan</label>
                    <select name="plan_id" id="act-plan-id" class="form-control" required>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">A new period starts now and ends in 1 month.</small>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-success">Activate</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Cancel with a required reason --}}
    <div class="modal fade" id="cancelSubscriptionModal" tabindex="-1">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="{{ route('backend.admin.subscription.update-status') }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="subscription_id" id="cancel-subscription-id">
                <input type="hidden" name="status" value="cancelled">
                <input type="hidden" name="redirect_to" value="list">
                <div class="modal-header">
                    <h5 class="modal-title">Cancel subscription: <span id="cancel-business-name"></span></h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <label for="cancellation-reason">Cancellation reason</label>
                    <textarea id="cancellation-reason" name="cancellation_reason" class="form-control"
                        rows="4" maxlength="2000" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Keep subscription</button>
                    <button type="submit" class="btn btn-danger">Cancel subscription</button>
                </div>
            </form>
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
                        className: 'business-cell'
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
                        data: 'cancellation_reason',
                        name: 'cancellation_reason',
                        orderable: false,
                        defaultContent: '—'
                    },
                    {
                        data: 'period',
                        name: 'period',
                        orderable: false
                    },
                    {
                        data: 'usage',
                        name: 'usage',
                        orderable: false,
                        searchable: false
                    },
                    {
                        data: 'payment',
                        name: 'payment'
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
                    [8, 'desc']
                ], // Created column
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

            // Delegated, because the buttons are rendered by DataTables
            $('#subscriptions-table').on('click', '.js-activate', function() {
                $('#act-business-id').val($(this).data('business-id'));
                $('#act-business-name').text($(this).data('business-name'));
                if ($(this).data('plan-id')) {
                    $('#act-plan-id').val($(this).data('plan-id'));
                }
            });

            $('#subscriptions-table').on('click', '.js-cancel-subscription', function() {
                $('#cancel-subscription-id').val($(this).data('subscription-id'));
                $('#cancel-business-name').text($(this).data('business-name'));
                $('#cancellation-reason').val('');
            });
        });
    </script>
@endpush
