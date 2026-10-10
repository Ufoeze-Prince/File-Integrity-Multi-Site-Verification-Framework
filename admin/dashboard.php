<?php
require __DIR__ . '/includes/auth.php';
require_login_page();

// Only these pages can be loaded, so ?page= can never include an arbitrary file.
$pages = [
    'websites' => ['title' => 'Websites',    'file' => 'websites.php'],
    'hashes'   => ['title' => 'File Hashes', 'file' => 'hashes.php'],
];
$page = $pages[$_GET['page'] ?? 'websites'] ?? $pages['websites'];

include __DIR__ . '/includes/header.php';
?>

<div id="wrapper">

    <?php include __DIR__ . '/includes/navigation.php'; ?>

    <div id="page-wrapper">
        <div class="container-fluid">

            <div class="row">
                <div class="col-lg-12">
                    <h1 class="page-header"><?= $page['title'] ?></h1>
                </div>
            </div>

            <?php include __DIR__ . '/pages/' . $page['file']; ?>

        </div>
    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
