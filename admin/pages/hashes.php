<?php
// Baseline hashes stored for every monitored website.
// The monitor raises an alert when a site reports a hash that differs from these.
?>
<div class="table-responsive">

    <div style="margin-bottom: 15px;">
        <button id="bulkDelete" class="btn btn-danger">🗑️ Delete Selected</button>
    </div>

    <table id="hashes_table" class="table table-bordered table-striped table-hover">
        <thead>
            <tr>
                <th style="width: 30px;"><input type="checkbox" id="select_all"></th>
                <th>ID</th>
                <th>Website Name</th>
                <th>File Name</th>
                <th>Hash</th>
                <th>Last Checked</th>
            </tr>
        </thead>
        <tbody></tbody>
    </table>
</div>

<style>
    #select_all { cursor: pointer; }
    .table th, .table td { vertical-align: middle !important; text-align: center; }
</style>

<script>
    $(document).ready(function() {
        var dataTable = $('#hashes_table').DataTable({
            processing: true,
            serverSide: true,
            order: [],
            ajax: {
                url: 'actions/hashes.php',
                type: 'POST',
                data: function(d) { d.action = 'fetch'; }
            },
            columnDefs: [
                { targets: 0, orderable: false },
                {
                    // Show "3 hours ago" instead of the raw timestamp (stored in UTC)
                    targets: 5,
                    render: function(data, type) {
                        return type === 'display' && data ? timeAgo(data.replace(' ', 'T') + 'Z') : data;
                    }
                }
            ]
        });

        // Inline editing for filename and hash ("Last Checked" is set by the monitor)
        $('#hashes_table').on('draw.dt', function() {
            $('#hashes_table').Tabledit({
                url: 'actions/hashes.php',
                dataType: 'json',
                columns: {
                    identifier: [1, 'id'],
                    editable: [
                        [3, 'filename'],
                        [4, 'hash']
                    ]
                },
                restoreButton: false,
                onSuccess: function(data) {
                    if (data.action === 'delete') {
                        dataTable.ajax.reload(null, false);
                    }
                }
            });
        });

        $('#bulkDelete').on('click', function() {
            var ids = $('.row-select:checked').map(function() { return $(this).val(); }).get();

            if (ids.length === 0) {
                alert('Please select at least one record.');
                return;
            }
            if (!confirm('Are you sure you want to delete the selected records?')) return;

            $.post('actions/hashes.php', { action: 'bulk_delete', ids: ids }, function() {
                dataTable.ajax.reload(null, false);
            });
        });

        // "Select all" checkbox
        $(document).on('change', '#select_all', function() {
            $('.row-select').prop('checked', this.checked);
        });
        $(document).on('change', '.row-select', function() {
            $('#select_all').prop('checked', $('.row-select:checked').length === $('.row-select').length);
        });
    });
</script>
