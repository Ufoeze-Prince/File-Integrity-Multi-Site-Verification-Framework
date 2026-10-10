<?php
// Websites being monitored. Each one runs agent/generate_hash.php, and its
// "Regenerate URL" is the public address of that script.
?>
<div class="table-responsive">

    <div style="margin-bottom: 15px;">
        <button id="bulkDelete" class="btn btn-danger">🗑️ Delete Selected</button>
        <button id="addWebsite" class="btn btn-primary">✔️ Add New Website</button>
    </div>

    <table id="websites_table" class="table table-bordered table-striped table-hover">
        <thead>
            <tr>
                <th style="width: 30px;"><input type="checkbox" id="select_all"></th>
                <th>ID</th>
                <th>Site Name</th>
                <th>URL</th>
                <th>Regenerate URL</th>
                <th>Date Added</th>
                <th>Status</th>
            </tr>
        </thead>
    </table>
</div>

<style>
    #select_all { cursor: pointer; }
    .table th, .table td { vertical-align: middle !important; text-align: center; }
    .tabledit-toolbar .btn { margin-left: 4px; }
    .spin { animation: spin 0.8s linear infinite; }
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
</style>

<!-- Add website modal -->
<div id="addModal" class="modal" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Add Website</h4>
            </div>
            <form id="addForm">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="site_name">Website name</label>
                        <input class="form-control" type="text" id="site_name" name="site_name" required>
                    </div>
                    <div class="form-group">
                        <label for="url">URL</label>
                        <input class="form-control" type="url" id="url" name="url" placeholder="https://example.com" required>
                    </div>
                    <div class="form-group">
                        <label for="regenerate_url">Regenerate URL</label>
                        <input class="form-control" type="url" id="regenerate_url" name="regenerate_url" placeholder="https://example.com/generate_hash.php" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {
        var dataTable = $('#websites_table').DataTable({
            processing: true,
            serverSide: true,
            order: [],
            ajax: {
                url: 'actions/websites.php',
                type: 'POST',
                data: function(d) { d.action = 'fetch'; }
            },
            columnDefs: [
                { targets: 0, orderable: false }, // checkbox
                { targets: 6, orderable: false }  // status
            ]
        });

        // Take a new baseline snapshot of the site's hashes
        function snapshotButton(rowId) {
            return $('<button>')
                .addClass('btn btn-sm btn-warning tabledit-snapshot-button')
                .html('<span class="glyphicon glyphicon-camera"></span> Snapshot')
                .on('click', function(e) {
                    e.preventDefault();
                    var $b = $(this).prop('disabled', true)
                        .html('<i class="glyphicon glyphicon-refresh spin"></i> Scanning...');

                    $.ajax({
                        url: 'actions/snapshot.php',
                        type: 'POST',
                        data: { website_id: rowId },
                        success: function(response) { alert(response); },
                        error: function(xhr, status, error) { alert('❌ Error: ' + error); },
                        complete: function() {
                            $b.prop('disabled', false)
                                .html('<span class="glyphicon glyphicon-camera"></span> Snapshot');
                        }
                    });
                });
        }

        // Paused sites are skipped by the monitor
        function pauseButton(rowId, isPaused) {
            return $('<button>')
                .addClass('btn btn-sm tabledit-pause-button ' + (isPaused ? 'btn-success' : 'btn-default'))
                .text(isPaused ? 'Resume' : 'Pause')
                .on('click', function(e) {
                    e.preventDefault();
                    var $b = $(this).prop('disabled', true);

                    $.ajax({
                        url: 'actions/websites.php',
                        type: 'POST',
                        dataType: 'json',
                        data: { action: 'toggle_pause', id: rowId },
                        success: function() { dataTable.ajax.reload(null, false); },
                        error: function() { alert('Request failed.'); $b.prop('disabled', false); }
                    });
                });
        }

        $('#websites_table').on('draw.dt', function() {
            $('#websites_table').Tabledit({
                url: 'actions/websites.php',
                dataType: 'json',
                columns: {
                    identifier: [1, 'id'],
                    editable: [
                        [2, 'site_name'],
                        [3, 'url'],
                        [4, 'regenerate_url'],
                        [5, 'date']
                    ]
                },
                restoreButton: false,
                onDraw: function() {
                    setTimeout(function() {
                        // Edit the date with a date-time picker
                        $('input[name="date"]').each(function() {
                            var formatted = $(this).val().replace(' ', 'T').slice(0, 16);
                            $(this).attr('type', 'datetime-local').val(formatted);
                        });

                        // Add Snapshot and Pause/Resume next to Tabledit's edit/delete buttons
                        $('#websites_table tbody tr').each(function() {
                            var $row = $(this);
                            var $actions = $row.find('td:last-child');

                            if (!$actions.find('.tabledit-edit-button').length) return;
                            if ($actions.find('.tabledit-snapshot-button').length) return;

                            var rowId = $row.attr('id');
                            var isPaused = $row.find('.site-status').data('status') === 'paused';

                            $actions.append(snapshotButton(rowId), pauseButton(rowId, isPaused));
                        });
                    }, 100);
                },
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

            $.post('actions/websites.php', { action: 'bulk_delete', ids: ids }, function() {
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

        // Add website
        $('#addWebsite').on('click', function() {
            $('#addForm')[0].reset();
            $('#addModal').modal('show');
        });

        $('#addForm').on('submit', function(e) {
            e.preventDefault();

            $.ajax({
                type: 'POST',
                url: 'actions/websites.php',
                dataType: 'json',
                data: {
                    action: 'add',
                    site_name: $('#site_name').val(),
                    url: $('#url').val(),
                    regenerate_url: $('#regenerate_url').val()
                },
                success: function(response) {
                    if (response.success) {
                        $('#addModal').modal('hide');
                        dataTable.ajax.reload();
                    } else {
                        alert('Error: ' + response.error);
                    }
                },
                error: function(xhr) { alert('Request failed: ' + xhr.status); }
            });
        });
    });
</script>
