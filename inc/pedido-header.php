<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($orderPageTitle) ?> | Rangô Burger’s</title>
    <link rel="icon" type="image/jpeg" href="images/rango-logo.jpeg">
    <link rel="stylesheet" href="css/rango.css?v=delivery">
    <link rel="stylesheet" href="css/checkout.css?v=total-2">
    <?php if (!empty($orderCheckout)): ?>
        <script src="js/checkout.js?v=minimo-entrega" defer></script>
    <?php endif; ?>
</head>
<body class="order-page">
    <header class="order-brand">
        <div class="wrap">
            <a href="index.php" class="order-brand-link">
                <img src="images/rango-logo.jpeg" alt="" width="42" height="42">
                <span>Rangô Burger’s</span>
            </a>
        </div>
    </header>
