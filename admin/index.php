<?php
require __DIR__ . '/includes/auth.php';
start_admin_session();

if (is_logged_in()) {
    header('Location: dashboard.php');
    exit;
}

include __DIR__ . '/includes/header.php';
?>
<style>
    body {
        padding-top: 100px;
        background-color: rgb(206, 206, 206);
    }
</style>

<div class="container">
    <div class="row">
        <div class="col-md-4 col-md-offset-4">
            <div class="panel panel-default">
                <div class="panel-body text-center">

                    <h3><i class="fa fa-shield fa-4x"></i></h3>
                    <h2>Admin Login</h2>
                    <p id="login-message" class="text-danger"></p>

                    <form id="login-form" autocomplete="off" method="post">
                        <div class="form-group">
                            <div class="input-group">
                                <span class="input-group-addon"><i class="glyphicon glyphicon-envelope"></i></span>
                                <input required id="user" name="user" placeholder="Email" class="form-control" type="email">
                            </div>
                        </div>

                        <div class="form-group">
                            <div class="input-group">
                                <span class="input-group-addon"><i class="glyphicon glyphicon-lock"></i></span>
                                <input required id="password" name="password" placeholder="Password" class="form-control" type="password">
                                <span class="input-group-addon">
                                    <a href="#" id="toggle-password"><i class="glyphicon glyphicon-eye-close"></i></a>
                                </span>
                            </div>
                        </div>

                        <div class="form-group">
                            <input class="btn btn-lg btn-primary btn-block" value="LOGIN" type="submit">
                        </div>
                    </form>

                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Show / hide the password
    $('#toggle-password').on('click', function(e) {
        e.preventDefault();
        var $input = $('#password');
        var show = $input.attr('type') === 'password';
        $input.attr('type', show ? 'text' : 'password');
        $(this).find('i').attr('class', 'glyphicon ' + (show ? 'glyphicon-eye-open' : 'glyphicon-eye-close'));
    });

    $('#login-form').on('submit', function(e) {
        e.preventDefault();

        $.post('actions/login.php', $(this).serialize())
            .done(function(response) {
                if (response.trim() === 'ok') {
                    window.location = 'dashboard.php';
                } else {
                    $('#login-message').text(response);
                }
            })
            .fail(function() {
                $('#login-message').text('Login request failed.');
            });
    });
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
