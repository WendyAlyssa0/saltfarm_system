<?php
include("../../includes/optional_auth.php");
include("../../config/database.php");

$sf_prefix = "../../";


/* =========================================================
   GUEST MODE
========================================================= */

if ($is_guest) {

    $sf_mode = 'guest';

    $sf_product_href_prefix = "farm_view.php?farm_id=";

    $sf_login_href = "../../auth/login.php?form=login";
    $sf_login_onclick = null;

    $sf_register_href = "../../auth/login.php?form=register";
    $sf_register_onclick = null;
    ?>

    <!DOCTYPE html>
    <html lang="en">

    <head>

        <meta charset="UTF-8">

        <title>
            Browse Farms | Salt Farm Marketplace
        </title>

        <meta
            name="viewport"
            content="width=device-width, initial-scale=1.0"
        >

        <link
            href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
            rel="stylesheet"
        >

        <link
            href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
            rel="stylesheet"
        >

        <style>

            body {
                margin: 0;

                background:
                    linear-gradient(
                        180deg,
                        #F7FBFE 0%,
                        #EEF6FA 100%
                    );

                font-family:
                    -apple-system,
                    BlinkMacSystemFont,
                    "Segoe UI",
                    Roboto,
                    sans-serif;
            }

        </style>

    </head>

    <body>

        <?php
        include("../../includes/storefront.php");
        ?>

    </body>

    </html>

    <?php


/* =========================================================
   LOGGED-IN BUYER MODE
========================================================= */

} else {

    $sf_mode = 'buyer';

    /*
     * Buyer already uses the system header,
     * so storefront.php should not create another navbar.
     */
    $sf_show_navbar = false;

    /*
     * Clicking a farm card opens its details page.
     */
    $sf_product_href_prefix =
        "farm_view.php?farm_id=";

    $sf_user_name =
        $_SESSION['name'] ?? 'Account';

    /*
     * Keep this available for storefront features
     * that may need the buyer order page.
     */
    $sf_order_href_prefix =
        "../orders/place_order.php?farm_id=";


    include("../../includes/header.php");
    ?>


    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap');

        /* =====================================================
           BROWSE FARMS PAGE HEADER (AESTHETIC)
           ===================================================== */

        .browse-page-header {
            margin-bottom: 24px;
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            padding: 0 4px;
        }


        .browse-page-header-text {
            min-width: 0;
        }


        .browse-page-header h1 {
            margin: 0;
            color: #2B6F9F; /* Premium Blue */
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 28px;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.6px;
        }


        .browse-page-header p {
            margin: 6px 0 0;
            color: #64748b;
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            font-weight: 500;
            line-height: 1.5;
        }


        @media (max-width: 700px) {

            .browse-page-header {
                margin-bottom: 16px;
            }

            .browse-page-header h1 {
                font-size: 24px;
            }
            
            .browse-page-header p {
                font-size: 13px;
            }
        }

    </style>


    <div class="browse-page-header">

        <div class="browse-page-header-text">

            <h1>
                Browse Farms
            </h1>

            <p>
                Discover available salt directly from local farms.
            </p>

        </div>

    </div>


    <?php

    /*
     * Filters, sorting, farm cards,
     * search logic, and card links.
     */
    include("../../includes/storefront.php");


    include("../../includes/footer.php");
}
?>