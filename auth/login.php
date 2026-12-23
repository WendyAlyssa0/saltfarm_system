<?php
session_start();
include("../config/database.php");
 
$oauth_hint = null;
if (!empty($_GET['oauth'])) {
    $p = preg_replace('/[^a-z0-9_-]/i', '', (string) $_GET['oauth']);
    $oauth_hint = $p ?: 'google';
}
$oauth_label = null;
if ($oauth_hint !== null) {
    $map = ['google'=>'Google','facebook'=>'Facebook','microsoft'=>'Microsoft'];
    $oauth_label = $map[strtolower($oauth_hint)] ?? ucfirst(strtolower($oauth_hint));
}
 
$error = $success = null;
 
if (isset($_POST['login'])) {
    $email = trim($_POST['login_email'] ?? '');
    $pw    = $_POST['login_password'] ?? '';
    $login_mode = $_POST['login_mode'] ?? 'buying';
    $stmt = mysqli_prepare(
    $conn,
    "SELECT
        user_id,
        name,
        email,
        password,
        role,
        status,
        seller_status
     FROM users
     WHERE email = ?
     AND role = 'user'
     LIMIT 1"
);
    mysqli_stmt_bind_param($stmt,'s',$email);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($res && mysqli_num_rows($res)===1) {
        $u = mysqli_fetch_assoc($res);
        if ($u['status']!=='active') $error="Your account is inactive.";
        elseif (password_verify($pw, $u['password'])) {
 
    if (
        $login_mode === 'selling' &&
        ($u['seller_status'] ?? 'none') !== 'approved'
    ) {
 
        if (($u['seller_status'] ?? 'none') === 'pending') {
            $error = "Your seller application is still pending approval.";
        } elseif (($u['seller_status'] ?? 'none') === 'rejected') {
            $error = "Your seller application was rejected.";
        } else {
            $error = "Seller access is not available for this account yet. Please apply as a seller and wait for admin approval.";
        }
 
    } else {
 
        $_SESSION['user_id'] = $u['user_id'];
        $_SESSION['name'] = $u['name'];
        $_SESSION['role'] = $u['role'];
 
        $_SESSION['current_view'] =
            $login_mode === 'selling'
                ? 'selling'
                : 'buying';
 
        header("Location: ../user/home.php");
        exit();
    }
} else $error="Incorrect password.";
    } else $error="No account found.";
}
 
if (isset($_POST['register'])) {

    $first_name = trim($_POST['register_first_name'] ?? '');
    $middle_name = trim($_POST['register_middle_name'] ?? '');
    $last_name = trim($_POST['register_last_name'] ?? '');
    $email = trim($_POST['register_email'] ?? '');

    $password = $_POST['register_password'] ?? '';
    $confirm_password = $_POST['register_confirm_password'] ?? '';

    $name_parts = array_filter(
        [$first_name, $middle_name, $last_name],
        fn($p) => $p !== ''
    );

    $name = implode(' ', $name_parts);

    // Required name validation
    if ($first_name === '' || $last_name === '') {

        $error = "First name and last name are required.";

    // Email validation
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    // Password length validation
    } elseif (strlen($password) < 8) {

        $error = "Password must contain at least 8 characters.";

    // Password matching validation
    } elseif ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    } else {

        // Check if email already exists
        $chk = mysqli_prepare(
            $conn,
            "SELECT user_id FROM users WHERE email = ? LIMIT 1"
        );

        mysqli_stmt_bind_param($chk, 's', $email);
        mysqli_stmt_execute($chk);

        $result = mysqli_stmt_get_result($chk);

        if (mysqli_num_rows($result) > 0) {

            $error = "Email already registered.";

        } else {

            // Hash password before saving
            $hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $middle_name_param =
                $middle_name !== '' ? $middle_name : null;

            $ins = mysqli_prepare(
                $conn,
                "INSERT INTO users
                (name, first_name, middle_name, last_name,
                 email, password, role, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'user', 'active')"
            );

            mysqli_stmt_bind_param(
                $ins,
                'ssssss',
                $name,
                $first_name,
                $middle_name_param,
                $last_name,
                $email,
                $hash
            );

            if (mysqli_stmt_execute($ins)) {

                $success = "Account created. You may now log in.";

            } else {

                $error = "Unable to create account. Please try again.";
            }
        }
    }
}
 
$requestedForm = $_GET['form'] ?? null;
$showIntro  = !isset($_POST['login']) && !isset($_POST['register']) && $requestedForm !== 'login' && $requestedForm !== 'register';
$activeForm = ((isset($_POST['register']) && !$success) || $requestedForm === 'register') ? 'register' : 'login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Salt Farm — Management System</title>
 
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&family=Geist:wght@300;400;500;600;700&display=swap" rel="stylesheet">
 
<style>
*,*::before,*::after{
    box-sizing:border-box;
    margin:0;
    padding:0;
}

/* Required field asterisk */
.required-mark {
    color: #dc3545;
    font-size: 13px;
    font-weight: 700;
    margin-left: 3px;
}

/* Browser validation highlight */
.field:has(input:focus:invalid) {
    border-color: #dc3545;
}

/* Valid focused input */
.field:has(input:focus:valid) {
    border-color: #198754;
}
 
html{
    scrollbar-width:none;
    -ms-overflow-style:none;
}
 
html::-webkit-scrollbar{
    display:none;
}
 
:root{
    --navy:#0A1D35;
    --navy-2:#112440;
    --navy-3:#163460;
    --blue:#174C9E;
    --blue-2:#0F3D85;
    --accent:#1E78F0;
    --accent-2:#1668DB;
    --white:#FFFFFF;
    --soft:#F7FAFE;
    --field:#F2F5FA;
    --muted:#8896AE;
    --border:rgba(10,29,53,0.10);
    --border-2:rgba(10,29,53,0.16);
}
 
html,body{
    height:100%;
    font-family:'Geist',system-ui,sans-serif;
    background:#F4F6F9;
    overflow:hidden;
    color:var(--navy);
}
 
.scene{
    position:fixed;
    inset:0;
    overflow:hidden;
}
 
.slides{
    display:flex;
    width:200%;
    height:100%;
    transition:transform .75s cubic-bezier(.77,0,.18,1);
}
 
.slides.show-auth{
    transform:translateX(-50%);
}
 
.slide{
    width:50%;
    height:100%;
}
 
/* ---------- Storefront slide (unchanged) ---------- */
#slide-intro{
    display:block !important;
    overflow:hidden;
}
#slide-intro .zst-scroll{
    height:100%;
    overflow-y:auto;
}
 
/* ---------- Auth slide : background with blue circles ---------- */
#slide-auth{
    position:relative;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:22px 20px;
    overflow:hidden;
    background:
        radial-gradient(circle at -3% -6%, rgba(35,94,135,0.22) 0 250px, transparent 253px),
        radial-gradient(circle at 108% 112%, rgba(35,94,135,0.95) 0 300px, transparent 303px),
        linear-gradient(135deg,#F9FBFE 0%,#EEF3FA 100%);
}
 
#slide-auth::before{
    content:'';
    position:absolute;
    inset:0;
    background-image:radial-gradient(circle,rgba(18,53,79,0.16) 1px,transparent 1.2px);
    background-size:24px 24px;
    opacity:.20;
    pointer-events:none;
}
 
#slide-auth::after{
    content:'';
    position:absolute;
    width:280px;
    height:280px;
    border-radius:50%;
    right:-130px;
    bottom:-150px;
    background:linear-gradient(135deg,rgba(35,94,135,0.96),rgba(18,53,79,0.92));
    pointer-events:none;
}
 
/* ---------- Floating card ---------- */
.auth-card{
    position:relative;
    z-index:1;
    width:min(980px,92vw);
    height:min(610px,calc(100vh - 44px));
    min-height:540px;
    border-radius:24px;
    overflow:hidden;
    background:var(--white);
    box-shadow:0 30px 80px rgba(18,53,79,0.14), 0 2px 8px rgba(18,53,79,0.04);
    animation:cardReveal .65s cubic-bezier(.22,1,.36,1) both;
}
 
/* Right-hand photo with the wavy edge */
.card-photo{
    position:absolute;
    top:0;
    right:0;
    bottom:0;
    width:52%;
    z-index:1;
    pointer-events:none;
}
 
.card-photo-img{
    position:absolute;
    inset:0;
    overflow:hidden;
    clip-path:url(#blobClip);
}
 
/* the picture itself is enlarged and nudged right so the baskets and the
   salt beds are no longer hidden behind the wavy edge */
.card-photo-pic{
    position:absolute;
    inset:0;
    background:url('../assets/css/img/farmbani.png') 30% 62%/cover no-repeat;
    transform:scale(1.18) translateX(10%);
    transform-origin:60% 60%;
}
 
.card-photo-img::after{
    content:'';
    position:absolute;
    inset:0;
    background:linear-gradient(to top,rgba(7,21,39,0.35) 0%,transparent 40%);
    pointer-events:none;
}
 
.card-photo-line{
    position:absolute;
    inset:0;
    width:100%;
    height:100%;
    overflow:visible;
}
 
.card-photo-line path{
    fill:none;
    stroke:rgba(43,111,159,0.30);
    stroke-width:1.4;
    stroke-dasharray:6 6;
    vector-effect:non-scaling-stroke;
}
 
.photo-tag{
    position:absolute;
    right:34px;
    bottom:30px;
    text-align:right;
    color:var(--white);
    text-shadow:0 2px 18px rgba(0,0,0,0.35);
}
 
.photo-tag strong{
    display:block;
    font-size:20px;
    font-weight:700;
    letter-spacing:-0.02em;
}
 
.photo-tag span{
    font-size:13px;
    opacity:.88;
}
 
/* Left-hand content */
.card-main{
    position:relative;
    z-index:2;
    width:50%;
    height:100%;
    padding:26px 18px 22px 44px;
    display:flex;
    flex-direction:column;
}
 
.topbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    flex-shrink:0;
    margin-bottom:22px;
}
 
.brand{
    display:flex;
    align-items:center;
    gap:10px;
    min-width:0;
}
 
.brand img{
    width:38px;
    height:38px;
    object-fit:contain;
    flex-shrink:0;
}
 
.brand span{
    font-size:15px;
    font-weight:700;
    letter-spacing:-0.02em;
    color:var(--navy);
    white-space:nowrap;
}
 
.topnav{
    display:flex;
    align-items:center;
    gap:16px;
}
 
.tab,
.navlink{
    border:none;
    background:transparent;
    font:inherit;
    font-size:12.5px;
    font-weight:600;
    color:rgba(18,53,79,0.42);
    cursor:pointer;
    padding:4px 0;
    transition:color .2s ease;
}
 
.tab:hover,
.navlink:hover{
    color:var(--navy);
}
 
.tab.active{
    color:var(--accent);
}
 
.forms-wrap{
    overflow:hidden;
    flex:1;
    position:relative;
}
 
.slider{
    display:flex;
    height:100%;
    transition:transform .36s cubic-bezier(.22,1,.36,1);
}
 
.pane{
    flex:0 0 100%;
    max-height:100%;
    overflow-y:auto;
    overflow-x:hidden;
    scrollbar-width:none;
    padding:2px 2px 18px 0;
}
 
.pane::-webkit-scrollbar{
    display:none;
}
 
.fhead{
    margin-bottom:16px;
}
 
.eyebrow{
    display:block;
    font-size:10.5px;
    font-weight:700;
    letter-spacing:0.14em;
    text-transform:uppercase;
    color:var(--muted);
    margin-bottom:8px;
}
 
.fhead h3{
    font-size:38px;
    color:#0F2D44;
    font-weight:700;
    line-height:1.05;
    letter-spacing:-0.04em;
}
 
.fhead h3 .dot{
    color:var(--accent);
}
 
.fhead p{
    margin-top:10px;
    font-size:12.5px;
    color:var(--muted);
}
 
.fhead p a{
    color:var(--accent);
    font-weight:600;
    text-decoration:none;
}
 
.fhead p a:hover{
    text-decoration:underline;
}
 
.alert{
    padding:9px 12px;
    border-radius:10px;
    font-size:11.5px;
    margin-bottom:12px;
    line-height:1.4;
    border:1px solid rgba(18,53,79,0.12);
    background:rgba(18,53,79,0.04);
    color:var(--navy);
}
 
.ae{
    border-color:rgba(214,48,49,0.28);
    background:rgba(214,48,49,0.06);
    color:#B02A2A;
}
 
.as{
    border-color:rgba(22,163,74,0.30);
    background:rgba(22,163,74,0.07);
    color:#177A3C;
}
 
.ai{
    display:flex;
    gap:8px;
    align-items:flex-start;
}
 
.fgroup{
    margin-bottom:10px;
}
 
.frow2{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:10px;
}
 
/* Filled input with a small label inside, like the reference */
.field{
    display:flex;
    align-items:center;
    gap:10px;
    min-height:50px;
    padding:7px 14px;
    border:1.5px solid transparent;
    border-radius:12px;
    background:var(--field);
    transition:all .2s ease;
}
 
.field:focus-within{
    background:var(--white);
    border-color:var(--accent);
    box-shadow:0 0 0 4px rgba(43,111,159,0.10);
}
 
.fcol{
    flex:1;
    min-width:0;
    display:flex;
    flex-direction:column;
    gap:1px;
}
 
.flabel{
    display:block;
    font-size:9.5px;
    font-weight:600;
    color:var(--muted);
    letter-spacing:0.02em;
    line-height:1.2;
}
 
.flabel .opt{
    font-weight:400;
}
 
.field input{
    width:100%;
    min-width:0;
    border:none;
    outline:none;
    background:transparent;
    color:var(--navy);
    font:inherit;
    font-size:13px;
    font-weight:600;
    line-height:1.3;
}
 
.field input::placeholder{
    color:rgba(18,53,79,0.30);
    font-weight:400;
}
 
.field > i{
    color:rgba(18,53,79,0.38);
    font-size:16px;
    flex-shrink:0;
}
 
.tpw{
    border:none;
    background:transparent;
    color:rgba(18,53,79,0.42);
    cursor:pointer;
    font-size:16px;
    padding:2px;
    display:grid;
    place-items:center;
}
 
.tpw:hover{
    color:var(--accent);
}
 
/* Buyer / Seller toggle */
.login-mode-options{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:10px;
}
 
.login-mode-option{
    cursor:pointer;
}
 
.login-mode-option input{
    display:none;
}
 
.login-mode-option span{
    min-height:42px;
    border-radius:12px;
    background:var(--field);
    border:1.5px solid transparent;
    display:flex;
    align-items:center;
    justify-content:center;
    gap:7px;
    font-size:12px;
    font-weight:600;
    color:rgba(18,53,79,0.55);
    transition:all .2s ease;
}
 
.login-mode-option input:checked + span{
    border-color:var(--accent);
    background:rgba(43,111,159,0.08);
    color:var(--accent);
}
 
.frow{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:14px;
    margin:2px 0 14px;
}
 
.remember{
    display:flex;
    align-items:center;
    gap:8px;
    color:#26324A;
    font-size:12px;
    cursor:pointer;
}
 
.remember input{
    appearance:none;
    width:16px;
    height:16px;
    border:1.5px solid rgba(18,53,79,0.22);
    border-radius:5px;
    background:#fff;
    cursor:pointer;
    position:relative;
    flex-shrink:0;
}
 
.remember input:checked{
    background:var(--accent);
    border-color:var(--accent);
}
 
.remember input:checked::after{
    content:'';
    position:absolute;
    left:4px;
    top:1px;
    width:5px;
    height:9px;
    border:solid #fff;
    border-width:0 2px 2px 0;
    transform:rotate(45deg);
}
 
.flink{
    color:var(--accent);
    font-size:12px;
    font-weight:600;
    text-decoration:none;
    white-space:nowrap;
}
 
.flink:hover{
    text-decoration:underline;
}
 
.btn{
    width:100%;
    height:48px;
    border:none;
    border-radius:24px;
    background:var(--accent);
    color:var(--white);
    font:inherit;
    font-size:14px;
    font-weight:700;
    cursor:pointer;
    display:flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    transition:all .22s ease;
    box-shadow:0 8px 16px rgba(43,111,159,0.24);
}
 
.btn:hover{
    background:var(--accent-2);
    transform:translateY(-2px);
    box-shadow:0 10px 20px rgba(43,111,159,0.30);
}
 
.btn:active{
    transform:translateY(0);
}
 
.div{
    display:flex;
    align-items:center;
    gap:12px;
    margin:14px 0 12px;
    color:rgba(18,53,79,0.45);
    font-size:11.5px;
    font-weight:500;
}
 
.div::before,
.div::after{
    content:'';
    flex:1;
    height:1px;
    background:rgba(18,53,79,0.10);
}
 
.socials{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:10px;
}
 
.soc{
    height:42px;
    border-radius:12px;
    background:var(--field);
    display:grid;
    place-items:center;
    text-decoration:none;
    transition:all .22s ease;
}
 
.soc i{
    font-size:18px;
}
 
.soc[aria-label="Google"] i{ color:#4285F4; }
.soc[aria-label="Facebook"] i{ color:#1877F2; }
.soc[aria-label="Microsoft"] i{ color:#F25022; }
 
.soc:hover{
    transform:translateY(-2px);
    background:var(--white);
    box-shadow:0 10px 22px rgba(18,53,79,0.10);
}
 
.note{
    margin-top:12px;
    text-align:center;
    color:rgba(18,53,79,0.50);
    font-size:12px;
    line-height:1.5;
}
 
.note a{
    color:var(--accent);
    font-weight:700;
    text-decoration:none;
}
 
.note a:hover{
    text-decoration:underline;
}
 
@keyframes cardReveal{
    from{
        opacity:0;
        transform:translateY(28px) scale(.97);
    }
    to{
        opacity:1;
        transform:none;
    }
}
 
@media(max-width:1100px){
    .auth-card{
        width:min(920px,92vw);
    }
    .card-main{
        width:54%;
        padding-left:36px;
    }
}
 
@media(max-height:690px){
    .auth-card{
        height:min(580px,calc(100vh - 36px));
        min-height:520px;
    }
    .card-main{
        padding-top:20px;
        padding-bottom:16px;
    }
    .topbar{
        margin-bottom:14px;
    }
    .fhead h3{
        font-size:32px;
    }
    .fhead{
        margin-bottom:12px;
    }
    .field{
        min-height:46px;
        padding-top:5px;
        padding-bottom:5px;
    }
    .btn{
        height:44px;
    }
    .soc{
        height:38px;
    }
}
 
@media(max-width:850px){
    #slide-auth{
        padding:16px;
    }
    .auth-card{
        width:min(440px,94vw);
        height:auto;
        min-height:auto;
        max-height:calc(100vh - 32px);
        overflow-y:auto;
    }
    .card-photo{
        display:none;
    }
    .card-main{
        width:100%;
        height:auto;
        padding:26px 24px 26px;
    }
    .forms-wrap{
        flex:none;
    }
    .slider{
        height:auto;
        align-items:flex-start;
    }
    .pane{
        max-height:none;
        overflow:visible;
    }
}
 
@media(max-width:440px){
    .auth-card{
        border-radius:20px;
    }
    .card-main{
        padding:22px 18px 22px;
    }
    .fhead h3{
        font-size:30px;
    }
    .frow2{
        grid-template-columns:1fr;
    }
    .topnav{
        gap:12px;
    }
}
 
/* =========================================================
   Motion & polish
   ========================================================= */
 
@keyframes fadeUp{
    from{ opacity:0; transform:translateY(16px); }
    to{ opacity:1; transform:none; }
}
 
@keyframes photoIn{
    from{ opacity:0; transform:scale(1.10); }
    to{ opacity:1; transform:scale(1); }
}
 
@keyframes lineIn{
    from{ opacity:0; transform:translateX(24px); }
    to{ opacity:1; transform:none; }
}
 
@keyframes dashFlow{
    to{ stroke-dashoffset:-48; }
}
 
@keyframes floatCircle{
    0%,100%{ transform:translate(0,0); }
    50%{ transform:translate(-14px,-12px); }
}
 
@keyframes shake{
    0%,100%{ transform:translateX(0); }
    20%{ transform:translateX(-6px); }
    40%{ transform:translateX(5px); }
    60%{ transform:translateX(-4px); }
    80%{ transform:translateX(3px); }
}
 
/* photo + dashed line */
.card-photo-img{
    animation:photoIn 1.2s cubic-bezier(.22,1,.36,1) both .15s;
}
 
.card-photo-line{
    animation:lineIn .9s cubic-bezier(.22,1,.36,1) both .35s;
}
 
.card-photo-line path{
    animation:dashFlow 7s linear infinite;
}
 
/* floating background circle (bottom right) */
#slide-auth::after{
    animation:floatCircle 9s ease-in-out infinite;
}
 
/* topbar */
.topbar{
    animation:fadeUp .6s cubic-bezier(.22,1,.36,1) both .1s;
}
 
.tab,
.navlink{
    position:relative;
}
 
.tab::after,
.navlink::after{
    content:'';
    position:absolute;
    left:0;
    right:0;
    bottom:-2px;
    height:2px;
    border-radius:2px;
    background:var(--accent);
    transform:scaleX(0);
    transform-origin:left;
    transition:transform .3s cubic-bezier(.22,1,.36,1);
}
 
.tab.active::after,
.tab:hover::after,
.navlink:hover::after{
    transform:scaleX(1);
}
 
/* staggered entrance for whichever pane is showing (login or sign up) */
.pane .fhead,
.pane form > *{
    opacity:0;
}
 
.pane.play .fhead,
.pane.play form > *{
    animation:fadeUp .55s cubic-bezier(.22,1,.36,1) both;
}
 
.pane.play .fhead{ animation-delay:.05s; }
.pane.play form > *:nth-child(1){ animation-delay:.10s; }
.pane.play form > *:nth-child(2){ animation-delay:.16s; }
.pane.play form > *:nth-child(3){ animation-delay:.22s; }
.pane.play form > *:nth-child(4){ animation-delay:.28s; }
.pane.play form > *:nth-child(5){ animation-delay:.34s; }
.pane.play form > *:nth-child(6){ animation-delay:.40s; }
.pane.play form > *:nth-child(7){ animation-delay:.46s; }
.pane.play form > *:nth-child(8){ animation-delay:.52s; }
.pane.play form > *:nth-child(9){ animation-delay:.58s; }
.pane.play form > *:nth-child(10){ animation-delay:.64s; }
 
/* errors shake once */
.alert.ae{
    animation:shake .45s ease both;
}
 
/* field polish */
.field:focus-within .flabel{
    color:var(--accent);
}
 
.field:focus-within > i{
    color:var(--accent);
}
 
.field:hover:not(:focus-within){
    background:#EBF0F8;
}
 
/* buttons */
.btn{
    position:relative;
    overflow:hidden;
}
 
.btn::after{
    content:'';
    position:absolute;
    top:0;
    left:-60%;
    width:40%;
    height:100%;
    background:linear-gradient(100deg,transparent,rgba(255,255,255,0.35),transparent);
    transform:skewX(-20deg);
    transition:left .6s ease;
}
 
.btn:hover::after{
    left:130%;
}
 
.login-mode-option span i{
    transition:transform .25s ease;
}
 
.login-mode-option:hover span i{
    transform:translateY(-2px) scale(1.1);
}
 
.soc i{
    transition:transform .25s ease;
}
 
.soc:hover i{
    transform:scale(1.15);
}
 
.note a{
    display:inline-flex;
    align-items:center;
    gap:5px;
    font-size:11.5px;
    opacity:.8;
    transition:opacity .2s ease;
}
 
.note a:hover{
    opacity:1;
}
 
/* ---------- bigger background circle with soft rings ---------- */
#slide-auth::after{
    width:620px;
    height:620px;
    right:-260px;
    bottom:-290px;
    box-shadow:
        0 0 0 46px rgba(35,94,135,0.10),
        0 0 0 100px rgba(35,94,135,0.05);
}
 
/* ---------- extra design ---------- */
.auth-card{
    background:
        radial-gradient(circle at 0% 0%, rgba(43,111,159,0.08), transparent 42%),
        radial-gradient(circle at 40% 110%, rgba(43,111,159,0.06), transparent 40%),
        #fff;
}
 
.pane{
    display:flex;
    flex-direction:column;
    justify-content:center;
    min-height:100%;
}
 
.fhead h3 .dot{
    display:inline-block;
    animation:dotPulse 2.4s ease-in-out infinite;
}
 
@keyframes dotPulse{
    0%,100%{ transform:scale(1); }
    50%{ transform:scale(1.35); }
}
 
/* icons sit in small tinted chips */
.field > i,
.tpw{
    width:30px;
    height:30px;
    border-radius:9px;
    display:grid;
    place-items:center;
    background:rgba(43,111,159,0.09);
    color:var(--accent);
    font-size:15px;
    flex-shrink:0;
    transition:background .2s ease, color .2s ease, transform .2s ease;
}
 
.field:focus-within > i{
    background:var(--accent);
    color:#fff;
}
 
.tpw:hover{
    background:var(--accent);
    color:#fff;
    transform:scale(1.06);
}
 
.field{
    border-radius:14px;
    box-shadow:inset 0 0 0 1px rgba(18,53,79,0.04);
}
 
.field:focus-within{
    box-shadow:0 0 0 4px rgba(43,111,159,0.10);
}
 
.login-mode-option span{
    border-radius:14px;
}
 
.login-mode-option input:checked + span{
    box-shadow:0 8px 18px rgba(43,111,159,0.14);
}
 
/* logo badge on the photo */
.photo-badge{
    position:absolute;
    right:30px;
    bottom:28px;
    width:58px;
    height:58px;
    border-radius:50%;
    display:grid;
    place-items:center;
    background:rgba(255,255,255,0.92);
    border:1px solid rgba(255,255,255,0.7);
    box-shadow:0 14px 32px rgba(7,21,39,0.35);
    animation:badgeFloat 5s ease-in-out infinite;
}
 
.photo-badge img{
    width:36px;
    height:36px;
    object-fit:contain;
}
 
@keyframes badgeFloat{
    0%,100%{ transform:translateY(0); }
    50%{ transform:translateY(-8px); }
}
 
/* roomier layout when the screen is tall enough */
@media (min-height:760px){
    .fhead h3{ font-size:44px; }
    .fhead{ margin-bottom:22px; }
    .field{ min-height:56px; }
    .fgroup{ margin-bottom:13px; }
    .login-mode-option span{ min-height:46px; }
    .btn{ height:52px; font-size:15px; }
    .soc{ height:46px; }
}
 
@media (max-width:850px){
    #slide-auth::after{
        width:380px;
        height:380px;
        right:-170px;
        bottom:-190px;
    }
}
 
/* =========================================================
   v4 : bigger text & logo, styled background circles
   ========================================================= */
 
/* ---- background ---- */
#slide-auth{
    background:linear-gradient(135deg,#F9FBFE 0%,#E9F0FB 100%);
}
 
/* big dashed ring that slowly turns behind the bottom-right orb */
#slide-auth::after{
    content:'';
    width:860px;
    height:860px;
    right:-380px;
    bottom:-420px;
    border-radius:50%;
    background:none;
    border:2px dashed rgba(43,111,159,0.26);
    box-shadow:none;
    animation:spin 80s linear infinite;
}
 
.bg-orb,
.bg-dot{
    position:absolute;
    border-radius:50%;
    pointer-events:none;
    z-index:0;
}
 
.orb-a{
    width:560px;
    height:560px;
    right:-200px;
    bottom:-250px;
    background:radial-gradient(circle at 28% 24%,#4A93F5 0%,#2B6F9F 40%,#12354F 100%);
    box-shadow:
        0 0 0 38px rgba(43,111,159,0.10),
        0 0 0 84px rgba(43,111,159,0.06),
        0 40px 90px rgba(18,53,79,0.35);
    animation:orbFloat 10s ease-in-out infinite;
}
 
.orb-a::before{
    content:'';
    position:absolute;
    top:10%;
    left:12%;
    width:36%;
    height:22%;
    border-radius:50%;
    background:radial-gradient(ellipse,rgba(255,255,255,0.40),transparent 70%);
    filter:blur(6px);
    transform:rotate(-30deg);
}
 
.orb-a::after{
    content:'';
    position:absolute;
    inset:64px;
    border-radius:50%;
    border:1.5px dashed rgba(255,255,255,0.30);
    animation:spin 40s linear infinite reverse;
}
 
.orb-b{
    width:440px;
    height:440px;
    left:-180px;
    top:-200px;
    background:linear-gradient(135deg,rgba(43,111,159,0.32),rgba(43,111,159,0.14));
    box-shadow:
        0 0 0 36px rgba(43,111,159,0.07),
        0 0 0 80px rgba(43,111,159,0.04);
    animation:orbFloat 12s ease-in-out infinite reverse;
}
 
.orb-b::after{
    content:'';
    position:absolute;
    inset:54px;
    border-radius:50%;
    border:1.5px dashed rgba(43,111,159,0.32);
    animation:spin 50s linear infinite;
}
 
.dot-1{
    width:18px;
    height:18px;
    left:11%;
    bottom:14%;
    background:var(--accent);
    opacity:.55;
    animation:orbFloat 6s ease-in-out infinite;
}
 
.dot-2{
    width:11px;
    height:11px;
    right:17%;
    top:13%;
    background:var(--blue);
    opacity:.45;
    animation:orbFloat 7s ease-in-out infinite reverse;
}
 
.dot-3{
    width:24px;
    height:24px;
    left:31%;
    top:8%;
    border:3px solid rgba(43,111,159,0.40);
    animation:orbFloat 8s ease-in-out infinite;
}
 
@keyframes spin{
    to{ transform:rotate(360deg); }
}
 
@keyframes orbFloat{
    0%,100%{ transform:translate(0,0); }
    50%{ transform:translate(-12px,-14px); }
}
 
/* ---- card ---- */
.auth-card{
    height:min(670px,calc(100vh - 28px));
    min-height:520px;
    border:1px solid rgba(255,255,255,0.9);
    box-shadow:0 34px 90px rgba(18,53,79,0.20), 0 2px 8px rgba(18,53,79,0.05);
}
 
.card-main{
    padding-left:46px;
}
 
/* ---- logo ---- */
.brand{
    gap:12px;
}
 
.brand img{
    width:62px;
    height:62px;
    filter:drop-shadow(0 6px 12px rgba(18,53,79,0.20));
}
 
.brand span{
    font-size:21px;
    font-weight:800;
}
 
.photo-badge{
    width:92px;
    height:92px;
    right:32px;
    bottom:32px;
}
 
.photo-badge img{
    width:62px;
    height:62px;
}
 
/* ---- text sizes ---- */
.topnav{
    gap:18px;
}
 
.tab,
.navlink{
    font-size:14.5px;
    color:rgba(18,53,79,0.58);
}
 
.tab.active{
    color:var(--accent);
}
 
.fhead h3{
    font-size:48px;
    background:linear-gradient(90deg,#0F2D44 20%,#2B6F9F 100%);
    -webkit-background-clip:text;
    background-clip:text;
    -webkit-text-fill-color:transparent;
}
 
.fhead h3 .dot{
    -webkit-text-fill-color:var(--accent);
}
 
.fhead::after{
    content:'';
    display:block;
    width:48px;
    height:4px;
    margin-top:12px;
    border-radius:4px;
    background:linear-gradient(90deg,var(--accent),#8FBBDA);
}
 
.flabel{
    font-size:11.5px;
    color:rgba(18,53,79,0.55);
}
 
.field{
    min-height:60px;
    padding:8px 14px 8px 18px;
}
 
.field input{
    font-size:15.5px;
}
 
.login-mode-option span{
    font-size:14.5px;
    min-height:50px;
}
 
.remember,
.flink{
    font-size:14px;
}
 
.btn{
    height:56px;
    font-size:16.5px;
    letter-spacing:0.01em;
}
 
.div{
    font-size:13px;
}
 
.alert{
    font-size:13px;
}
 
.soc{
    height:50px;
}
 
.soc i{
    font-size:21px;
}
 
.socials:has(.admin){
    grid-template-columns:repeat(4,1fr);
}
 
.soc.admin{
    background:var(--navy);
}
 
.soc.admin i{
    color:#fff;
}
 
.soc.admin:hover{
    background:var(--navy-3);
}
 
/* ---- shorter screens: keep everything visible ---- */
@media (max-height:760px){
    .brand img{ width:50px; height:50px; }
    .brand span{ font-size:19px; }
    .topbar{ margin-bottom:10px; }
    .fhead{ margin-bottom:12px; }
    .fhead h3{ font-size:38px; }
    .fhead::after{ margin-top:8px; height:3px; }
    .fgroup{ margin-bottom:9px; }
    .field{ min-height:52px; padding-top:5px; padding-bottom:5px; }
    .field input{ font-size:15px; }
    .login-mode-option span{ min-height:44px; }
    .frow{ margin-bottom:10px; }
    .btn{ height:48px; font-size:15.5px; }
    .div{ margin:10px 0 9px; }
    .soc{ height:44px; }
    .photo-badge{ width:78px; height:78px; }
    .photo-badge img{ width:52px; height:52px; }
}
 
@media (max-width:850px){
    .orb-a{ width:340px; height:340px; right:-150px; bottom:-160px; }
    .orb-b{ width:260px; height:260px; left:-110px; top:-120px; }
    #slide-auth::after{ width:520px; height:520px; right:-240px; bottom:-260px; }
    .fhead h3{ font-size:40px; }
}
 
/* =========================================================
   v5 : calm navy background, no photo badge, bigger top logo
   ========================================================= */
 
#slide-auth{
    background:linear-gradient(135deg,#F8FAFD 0%,#ECF1F8 100%);
}
 
/* turning dashed ring: very faint */
#slide-auth::after{
    border:1.5px dashed rgba(35,94,135,0.14);
}
 
/* bottom-right : deep navy sphere, matte */
.orb-a{
    background:linear-gradient(145deg,#1E3A66 0%,#122C52 55%,#12354F 100%);
    box-shadow:
        0 0 0 40px rgba(35,94,135,0.07),
        0 0 0 90px rgba(35,94,135,0.04),
        0 30px 70px rgba(18,53,79,0.22);
}
 
.orb-a::before{
    display:none;
}
 
.orb-a::after{
    border:1.5px dashed rgba(255,255,255,0.14);
}
 
/* top-left : barely-there navy tint */
.orb-b{
    background:linear-gradient(135deg,rgba(35,94,135,0.10),rgba(35,94,135,0.04));
    box-shadow:
        0 0 0 36px rgba(35,94,135,0.035),
        0 0 0 80px rgba(35,94,135,0.02);
}
 
.orb-b::after{
    border:1.5px dashed rgba(35,94,135,0.16);
}
 
.dot-1{ background:rgba(35,94,135,0.30); opacity:1; width:14px; height:14px; }
.dot-2{ background:rgba(35,94,135,0.22); opacity:1; width:10px; height:10px; }
.dot-3{ border:2.5px solid rgba(35,94,135,0.22); width:22px; height:22px; }
 
/* logo on top, a little bigger */
.brand img{
    width:74px;
    height:74px;
}
 
.brand span{
    font-size:22px;
}
 
/* heading: stop the gradient from clipping the g and the dot */
.fhead h3{
    line-height:1.18;
    padding-bottom:.1em;
}
 
.fhead h3 .dot{
    display:inline;
    animation:none;
}
 
/* top links as soft pills */
.topnav{
    gap:4px;
}
 
.tab,
.navlink{
    padding:7px 13px;
    border-radius:999px;
    transition:background .25s ease, color .25s ease;
}
 
.tab::after,
.navlink::after{
    display:none;
}
 
.tab:hover,
.navlink:hover{
    background:rgba(18,53,79,0.06);
    color:var(--navy);
}
 
.tab.active,
.tab.active:hover{
    background:rgba(43,111,159,0.12);
    color:var(--accent);
}
 
/* button with sliding arrow */
.btn{
    background:linear-gradient(135deg,#3A82B5 0%,#235E87 100%);
}
 
.btn i{
    font-size:18px;
    transition:transform .25s ease;
}
 
.btn:hover i{
    transform:translateX(5px);
}
 
/* fields: accent bar slides in on focus */
.field{
    position:relative;
}
 
.field::before{
    content:'';
    position:absolute;
    left:0;
    top:50%;
    width:4px;
    height:0;
    border-radius:0 4px 4px 0;
    background:var(--accent);
    transform:translateY(-50%);
    transition:height .25s ease;
}
 
.field:focus-within::before{
    height:56%;
}
 
/* photo: soft inner border so the edge feels finished */
.card-photo-img::after{
    background:
        linear-gradient(to top,rgba(7,21,39,0.30) 0%,transparent 40%),
        linear-gradient(to bottom,rgba(255,255,255,0.10) 0%,transparent 25%);
}
 
@media (max-height:760px){
    .brand img{ width:60px; height:60px; }
}
 
@media (max-width:850px){
    .orb-a{ width:320px; height:320px; right:-140px; bottom:-150px; }
}
 
/* =========================================================
   v6 : Google + Admin buttons, segmented Buyer/Seller, extra polish
   ========================================================= */
 
/* ---- Google / Admin buttons with text ---- */
.socials,
.socials:has(.admin){
    grid-template-columns:1fr 1fr;
    gap:12px;
}
 
.socials:not(:has(.admin)){
    grid-template-columns:1fr;
}
 
.soc{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:10px;
    height:52px;
    border-radius:16px;
    background:var(--white);
    border:1.5px solid rgba(18,53,79,0.10);
    font-size:14.5px;
    font-weight:700;
    color:var(--navy);
    letter-spacing:0.01em;
}
 
.soc i{
    font-size:19px;
}
 
.soc:hover{
    border-color:rgba(43,111,159,0.35);
    box-shadow:0 12px 26px rgba(18,53,79,0.10);
}
 
.soc.admin{
    background:linear-gradient(135deg,#235E87,#12354F);
    border-color:transparent;
    color:#fff;
}
 
.soc.admin i{
    color:#fff;
}
 
.soc.admin:hover{
    background:linear-gradient(135deg,#1C4178,#0F2747);
    box-shadow:0 12px 26px rgba(18,53,79,0.30);
}
 
/* ---- Buyer / Seller : segmented control with sliding pill ---- */
.login-mode-options{
    position:relative;
    gap:0;
    padding:5px;
    border-radius:16px;
    background:var(--field);
    box-shadow:inset 0 0 0 1px rgba(18,53,79,0.04);
}
 
.login-mode-options::before{
    content:'';
    position:absolute;
    top:5px;
    left:5px;
    width:calc(50% - 5px);
    height:calc(100% - 10px);
    border-radius:12px;
    background:#fff;
    box-shadow:0 6px 16px rgba(43,111,159,0.18), 0 1px 3px rgba(18,53,79,0.08);
    transition:transform .38s cubic-bezier(.22,1,.36,1);
}
 
.login-mode-options:has(input[value="selling"]:checked)::before{
    transform:translateX(100%);
}
 
.login-mode-option span,
.login-mode-option input:checked + span{
    position:relative;
    z-index:1;
    background:transparent;
    border:none;
    box-shadow:none;
    min-height:42px;
    border-radius:12px;
}
 
.login-mode-option input:checked + span{
    color:var(--accent);
}
 
/* ---- heading underline grows in ---- */
@keyframes barGrow{
    from{ width:0; }
    to{ width:48px; }
}
 
.pane.play .fhead::after{
    animation:barGrow .7s cubic-bezier(.22,1,.36,1) both .3s;
}
 
/* ---- fields lift a touch on focus ---- */
.field{
    transition:all .25s ease;
}
 
.field:focus-within{
    transform:translateY(-1px);
    box-shadow:0 10px 24px rgba(43,111,159,0.14), 0 0 0 3px rgba(43,111,159,0.10);
}
 
/* ---- primary button: soft glow that breathes ---- */
@keyframes btnGlow{
    0%,100%{ box-shadow:0 10px 22px rgba(43,111,159,0.26); }
    50%{ box-shadow:0 14px 30px rgba(43,111,159,0.40); }
}
 
.btn{
    animation:btnGlow 3.2s ease-in-out infinite;
}
 
.btn:hover{
    animation:none;
}
 
/* ---- divider: small pill in the middle ---- */
.div{
    color:rgba(18,53,79,0.40);
    font-weight:600;
    letter-spacing:0.12em;
    text-transform:uppercase;
    font-size:11px;
}
 
/* ---- remember me ---- */
.remember:hover span{
    color:var(--navy);
}
 
@media (max-height:760px){
    .soc{ height:46px; }
    .login-mode-option span,
    .login-mode-option input:checked + span{ min-height:38px; }
}
 
/* =========================================================
   v7 : wavy photo edge redrawn to match the reference
   The photo layer now spans the whole card so the curve is
   drawn in card proportions (same as the reference image).
   ========================================================= */
 
.card-photo{
    left:0;
    width:100%;
}
 
.card-photo-img{
    transform-origin:100% 50%;
}
 
.card-photo-pic{
    left:44%;
}
 
/* soft white glow hugging the edge */
.card-photo-line path.edge-glow{
    fill:none;
    stroke:#fff;
    stroke-width:12;
    stroke-dasharray:none;
    opacity:.55;
    filter:blur(7px);
    animation:none;
}
 
/* the dashed guide line */
.card-photo-line path.edge-dash{
    fill:none;
    stroke:rgba(43,111,159,0.34);
    stroke-width:1.5;
    stroke-dasharray:7 7;
}
 
/* dotted decoration in the white space beside the curve */
.deco-dots{
    position:absolute;
    z-index:1;
    left:51%;
    top:38%;
    width:96px;
    height:96px;
    background-image:radial-gradient(circle,rgba(43,111,159,0.30) 1.6px,transparent 1.8px);
    background-size:16px 16px;
    -webkit-mask-image:radial-gradient(circle at 30% 30%,#000 25%,transparent 72%);
    mask-image:radial-gradient(circle at 30% 30%,#000 25%,transparent 72%);
    pointer-events:none;
    animation:fadeUp .8s cubic-bezier(.22,1,.36,1) both .5s, orbFloat 9s ease-in-out 1.4s infinite;
}
 
@media (max-width:850px){
    .deco-dots{ display:none; }
}
 
/* =========================================================
   v8 : flat pale-blue background with soft diagonal shapes
   ========================================================= */
 
#slide-auth{
    background:#E8EFF4;
}
 
/* remove the old dot grid and the big dashed ring */
#slide-auth::before,
#slide-auth::after{
    display:none;
}
 
.bg-geo{
    position:absolute;
    inset:0;
    width:100%;
    height:100%;
    z-index:0;
    pointer-events:none;
}
 
.geo{
    transform-box:fill-box;
    animation:geoDrift 16s ease-in-out infinite;
}
 
.geo-b{ animation-duration:20s; animation-delay:-4s; }
.geo-c{ animation-duration:24s; animation-delay:-9s; }
 
@keyframes geoDrift{
    0%,100%{ transform:translate(0,0); }
    50%{ transform:translate(-10px,8px); }
}
 
/* =========================================================
   v9 : palette built on #2B6F9F (scoped to the login slide)
   ========================================================= */
 
#slide-auth{
    --navy:#12354F;
    --navy-2:#17476A;
    --navy-3:#235E87;
    --blue:#2B6F9F;
    --accent:#2B6F9F;
    --accent-2:#235E87;
    --muted:#6F8FA8;
    --field:#EDF3F8;
}
 
#slide-auth ::selection{
    background:rgba(43,111,159,0.22);
}
 
.brand span{
    color:#12354F;
}
 
.tab,
.navlink{
    color:#5F86A3;
    letter-spacing:0.01em;
}
 
.flabel{
    color:#5F86A3;
    letter-spacing:0.03em;
}
 
.field input{
    color:#12354F;
}
 
.field input::placeholder{
    color:rgba(43,111,159,0.38);
}
 
.remember span{
    color:#35566F;
}
 
.div{
    color:#7F9DB3;
}
 
/* Admin = text only */
.soc.admin{
    background:linear-gradient(135deg,#2F73A3,#17476A);
    letter-spacing:0.05em;
    text-transform:uppercase;
    font-size:13.5px;
}
 
.soc.admin:hover{
    background:linear-gradient(135deg,#2B6F9F,#12354F);
}
 
.soc{
    font-size:14.5px;
}
 
/* =========================================================
   v10 : dashed guide now parallel to the edge, compact buttons,
         calmer / cleaner "premium" styling
   ========================================================= */
 
/* form column a little narrower so it never touches the curve */
.card-main{
    width:48%;
}
 
/* ---- card ---- */
.auth-card{
    border:1px solid rgba(255,255,255,0.95);
    box-shadow:
        0 1px 0 rgba(255,255,255,0.9) inset,
        0 40px 100px rgba(18,53,79,0.18),
        0 8px 24px rgba(18,53,79,0.06);
}
 
/* ---- heading ---- */
.fhead h3{
    font-size:46px;
    letter-spacing:-0.045em;
}
 
.fhead::after{
    width:36px;
    height:3px;
    margin-top:14px;
}
 
@keyframes barGrow{
    from{ width:0; }
    to{ width:36px; }
}
 
.fhead h3 .dot{
    animation:none;
}
 
/* ---- labels: small tracked caps ---- */
.flabel{
    font-size:10px;
    font-weight:700;
    letter-spacing:0.09em;
    text-transform:uppercase;
    color:#7C9AB0;
}
 
.flabel .opt{
    text-transform:none;
    letter-spacing:0;
}
 
/* ---- fields: white, hairline, soft shadow ---- */
.field{
    background:#fff;
    border:1px solid rgba(43,111,159,0.16);
    box-shadow:0 2px 8px rgba(18,53,79,0.04);
    border-radius:14px;
    min-height:58px;
}
 
.field:hover:not(:focus-within){
    background:#fff;
    border-color:rgba(43,111,159,0.32);
}
 
.field:focus-within{
    background:#fff;
    border-color:var(--accent);
    transform:none;
    box-shadow:0 0 0 4px rgba(43,111,159,0.12), 0 8px 20px rgba(43,111,159,0.10);
}
 
.field::before{
    display:none;
}
 
.field > i,
.tpw{
    background:transparent;
    color:#8EA9BC;
    width:26px;
    height:26px;
    font-size:17px;
}
 
.field:focus-within > i{
    background:transparent;
    color:var(--accent);
}
 
.tpw:hover{
    background:rgba(43,111,159,0.10);
    color:var(--accent);
    transform:none;
}
 
/* ---- Buyer / Seller ---- */
.login-mode-options{
    background:#EEF3F7;
    box-shadow:none;
    border-radius:14px;
}
 
.login-mode-options::before{
    box-shadow:0 4px 12px rgba(18,53,79,0.10);
}
 
/* ---- compact buttons ---- */
.btn{
    width:auto;
    min-width:190px;
    padding:0 34px;
    height:52px;
    border-radius:999px;
    background:linear-gradient(135deg,#3A82B5 0%,#2B6F9F 45%,#235E87 100%);
    font-size:15.5px;
    letter-spacing:0.02em;
    animation:none;
    box-shadow:0 12px 24px rgba(43,111,159,0.28);
}
 
.btn:hover{
    box-shadow:0 16px 30px rgba(43,111,159,0.34);
}
 
/* divider is dropped; Google / Admin sit as a quiet row under the button */
.div{
    display:none;
}
 
.socials,
.socials:has(.admin),
.socials:not(:has(.admin)){
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:10px;
    margin-top:14px;
}
 
.soc{
    width:auto;
    height:44px;
    padding:0 22px;
    border-radius:999px;
    font-size:13.5px;
    font-weight:700;
    background:#fff;
    border:1px solid rgba(43,111,159,0.18);
    box-shadow:0 2px 8px rgba(18,53,79,0.04);
}
 
.soc i{
    font-size:16px;
}
 
.soc.admin{
    background:transparent;
    border:1px solid rgba(43,111,159,0.35);
    color:#2B6F9F;
    box-shadow:none;
    font-size:12px;
    letter-spacing:0.12em;
}
 
.soc.admin:hover{
    background:#2B6F9F;
    color:#fff;
    border-color:#2B6F9F;
}
 
/* ---- remember / forgot row ---- */
.frow{
    margin:4px 0 18px;
}
 
.remember span{
    color:#5F7F96;
}
 
@media (max-height:760px){
    .field{ min-height:52px; }
    .btn{ height:48px; }
    .soc{ height:40px; }
    .frow{ margin-bottom:12px; }
    .socials,
    .socials:has(.admin),
    .socials:not(:has(.admin)){ margin-top:10px; }
}
 
/* =========================================================
   v11 : circle background is back (in #2B6F9F), centred button,
         top navigation no longer wraps
   ========================================================= */
 
#slide-auth{
    background:linear-gradient(135deg,#F3F7FA 0%,#E6EEF4 100%);
}
 
/* dot grid + slowly turning dashed ring are visible again */
#slide-auth::before,
#slide-auth::after{
    display:block;
}
 
.bg-geo{
    display:none;
}
 
.orb-a{
    background:linear-gradient(145deg,#3C86B6 0%,#2B6F9F 42%,#17476A 100%);
    box-shadow:
        0 0 0 40px rgba(43,111,159,0.10),
        0 0 0 90px rgba(43,111,159,0.06),
        0 30px 70px rgba(18,53,79,0.22);
}
 
.orb-a::after{
    border:1.5px dashed rgba(255,255,255,0.24);
}
 
.orb-b{
    background:linear-gradient(135deg,rgba(43,111,159,0.20),rgba(43,111,159,0.07));
    box-shadow:
        0 0 0 36px rgba(43,111,159,0.05),
        0 0 0 80px rgba(43,111,159,0.03);
}
 
.orb-b::after{
    border:1.5px dashed rgba(43,111,159,0.30);
}
 
.dot-1{ background:rgba(43,111,159,0.45); }
.dot-2{ background:rgba(43,111,159,0.32); }
.dot-3{ border-color:rgba(43,111,159,0.35); }
 
/* ---- top bar: wider than the form so nothing wraps ---- */
.topbar{
    width:128%;
    gap:18px;
}
 
.tab,
.navlink{
    white-space:nowrap;
}
 
.topnav{
    flex-shrink:0;
}
 
@media (max-width:850px){
    .topbar{ width:100%; }
}
 
/* ---- Log In button centred, with the Google / Admin row ---- */
.btn{
    display:flex;
    margin-left:auto;
    margin-right:auto;
}
 
.socials,
.socials:has(.admin),
.socials:not(:has(.admin)){
    justify-content:center;
}
 
/* =========================================================
   v12 : background circles and the dashed line are static
   ========================================================= */
 
.orb-a,
.orb-b,
.orb-a::after,
.orb-b::after,
.bg-dot,
#slide-auth::after,
.deco-dots,
.card-photo-line,
.card-photo-line path,
.card-photo-line path.edge-dash,
.card-photo-line path.edge-glow{
    animation:none !important;
}
 
@media (prefers-reduced-motion:reduce){
    *,*::before,*::after{
        animation:none !important;
        transition:none !important;
    }
    .pane .fhead,
    .pane form > *{
        opacity:1;
    }
}

/* =========================================================
   v13 : clean background + smaller login card
   ========================================================= */

/* clean, calm background: no circles, dots or rings */
.bg-orb,
.bg-dot{
    display:none !important;
}

/* softer card shadow to match the cleaner look */
.auth-card{
    border:1px solid rgba(43,111,159,0.08);
    box-shadow:0 24px 60px rgba(18,53,79,0.10), 0 2px 6px rgba(18,53,79,0.04);
}

/* smaller card (desktop only, mobile layout is untouched) */
@media (min-width:851px){
    .auth-card{
        width:min(820px,92vw);
        height:min(560px,calc(100vh - 40px));
        min-height:520px;
        border-radius:22px;
    }
    .card-main{ padding:22px 10px 18px 38px; }
    .brand{ gap:10px; }
    .brand img{ width:46px; height:46px; }
    .brand span{ font-size:18px; }
    .topbar{ margin-bottom:12px; }
    .tab,.navlink{ font-size:13px; padding:6px 11px; }
    .fhead{ margin-bottom:12px; }
    .fhead h3{ font-size:36px; }
    .fhead::after{ margin-top:10px; }
    .field{ min-height:50px; padding:6px 14px 6px 16px; border-radius:12px; }
    .field input{ font-size:14px; }
    .flabel{ font-size:9.5px; }
    .fgroup{ margin-bottom:9px; }
    .login-mode-option span,
    .login-mode-option input:checked + span{ min-height:38px; font-size:13px; }
    .frow{ margin:2px 0 12px; }
    .remember,.flink{ font-size:12.5px; }
    .btn{ height:46px; min-width:170px; font-size:14.5px; }
    .socials,
    .socials:has(.admin),
    .socials:not(:has(.admin)){ margin-top:10px; }
    .soc{ height:38px; padding:0 18px; font-size:13px; }
    .soc.admin{ font-size:11.5px; }
}

/* mobile: make sure the form takes the full card width */
@media (max-width:850px){
    .card-main{ width:100%; }
}

/* =========================================================
   v14 : photo background + waves, full-width buttons, extra polish
   ========================================================= */

/* ---- background: pale blue paper with soft blue shapes and fine grain ---- */
#slide-auth{
    background:#F3F7FC;
}
#slide-auth::after{
    display:none !important;
}
#slide-auth::before{
    content:'';
    display:block;
    position:absolute;
    inset:0;
    width:auto;
    height:auto;
    z-index:2;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.85' numOctaves='2' stitchTiles='stitch'/%3E%3CfeColorMatrix values='0 0 0 0 .17 0 0 0 0 .43 0 0 0 0 .62 0 0 0 .9 0'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
    background-size:200px 200px;
    background-repeat:repeat;
    opacity:.20;
    filter:none;
    pointer-events:none;
}
.bg-shapes{
    position:absolute;
    inset:0;
    width:100%;
    height:100%;
    z-index:1;
    pointer-events:none;
}

/* ---- card ---- */
.auth-card{
    z-index:3;
    border:3px solid #2B6F9F;
    border-radius:20px;
    background:#FBFDFF;
    box-shadow:0 18px 40px rgba(43,111,159,0.16);
}

/* ---- heading: subtitle instead of the little bar ---- */
.fhead::after{ display:none; }
.fsub{
    margin-top:6px;
    font-size:12.5px;
    color:#6F8FA8;
}

/* ---- frosted chip on the photo ---- */
.photo-chip{
    position:absolute;
    right:24px;
    bottom:22px;
    z-index:3;
    display:flex;
    align-items:center;
    gap:8px;
    padding:8px 14px;
    border-radius:999px;
    font-size:12px;
    font-weight:600;
    color:#fff;
    background:rgba(255,255,255,0.18);
    border:1px solid rgba(255,255,255,0.40);
    -webkit-backdrop-filter:blur(10px);
    backdrop-filter:blur(10px);
    text-shadow:0 1px 8px rgba(0,0,0,0.30);
    pointer-events:none;
}

/* ---- buttons: Log In spans the form, Google + Admin sit as a tidy pair ---- */
.btn{
    width:100%;
    min-width:0;
    margin:0;
    padding:0 24px;
    gap:10px;
    letter-spacing:0.03em;
    background:linear-gradient(135deg,#3A82B5 0%,#2B6F9F 50%,#1F5A85 100%);
    box-shadow:0 10px 22px rgba(43,111,159,0.30), inset 0 1px 0 rgba(255,255,255,0.22);
}

.div{
    display:flex;
    margin:12px 0 10px;
    font-size:10.5px;
    letter-spacing:0.14em;
    color:#8FA9BC;
}

.socials,
.socials:has(.admin),
.socials:not(:has(.admin)){
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:10px;
    margin-top:0;
}

.socials:not(:has(.admin)){
    grid-template-columns:1fr;
}

.soc{
    width:100%;
    height:40px;
    padding:0 12px;
    border-radius:12px;
    justify-content:center;
}

.soc.admin{
    background:rgba(43,111,159,0.08);
    border:1px solid rgba(43,111,159,0.28);
    color:#2B6F9F;
    letter-spacing:0.12em;
    box-shadow:none;
}

.soc.admin:hover{
    background:#2B6F9F;
    border-color:#2B6F9F;
    color:#fff;
}

@media (max-width:850px){
    .photo-chip{ display:none; }
}

/* =========================================================
   v15 : pure white background, scattered circles only
   ========================================================= */
#slide-auth{
    background:#FFFFFF;
}
#slide-auth::before,
#slide-auth::after{
    display:none !important;
}

/* =========================================================
   v16 : clean & minimal
   ========================================================= */

/* calm, plain background */
#slide-auth{
    background:radial-gradient(ellipse at 50% 40%,#FFFFFF 0%,#F4F7FA 62%,#EDF2F7 100%);
}
.bg-shapes,
.deco-dots,
.card-photo-line{
    display:none !important;
}

/* card */
.auth-card{
    background:#FFFFFF;
    box-shadow:0 20px 50px rgba(18,53,79,0.10);
}

/* heading: solid color, no gradient */
.fhead h3{
    background:none;
    -webkit-background-clip:border-box;
    background-clip:border-box;
    -webkit-text-fill-color:#12354F;
    color:#12354F;
}
.fhead h3 .dot{
    -webkit-text-fill-color:#2B6F9F;
}
.fsub{
    color:#7C93A6;
}

/* fields: flat, thin border, no shadows */
.field{
    background:#FFFFFF;
    border:1px solid #DCE6EE;
    box-shadow:none;
}
.field:hover:not(:focus-within){
    background:#FFFFFF;
    border-color:#B9CDDC;
}
.field:focus-within{
    border-color:#2B6F9F;
    box-shadow:0 0 0 3px rgba(43,111,159,0.12);
}
.login-mode-options{
    background:#F1F5F9;
}
.login-mode-options::before{
    box-shadow:0 1px 4px rgba(18,53,79,0.10);
}

/* primary button: solid color, no shine */
.btn{
    background:#2B6F9F;
    box-shadow:0 6px 14px rgba(43,111,159,0.25);
}
.btn:hover{
    background:#235E87;
    box-shadow:0 8px 18px rgba(43,111,159,0.30);
}
.btn::after{
    display:none;
}

/* Google / Admin */
.soc{
    border:1px solid #DCE6EE;
    box-shadow:none;
}
.soc:hover{
    box-shadow:none;
    border-color:#2B6F9F;
}
.soc.admin{
    background:#F1F6FA;
    border-color:#D3E2EC;
}

/* =========================================================
   v17 : blurred salt-farm photo background + dashed line back
   ========================================================= */
#slide-auth{
    background:#DCE9F5;
}
#slide-auth::before{
    content:'';
    display:block !important;
    position:absolute;
    inset:-16px;
    width:auto;
    height:auto;
    z-index:0;
    background:url("data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAkGBwgHBgkIBwgKCgkLDRYPDQwMDRsUFRAWIB0iIiAdHx8kKDQsJCYxJx8fLT0tMTU3Ojo6Iys/RD84QzQ5Ojf/2wBDAQoKCg0MDRoPDxo3JR8lNzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzc3Nzf/wAARCAOEBLADASIAAhEBAxEB/8QAHAAAAgMBAQEBAAAAAAAAAAAAAAECAwQFBgcI/8QAThAAAgEDAwEGBAMGAggEBQALAQIDAAQRBRIhMQYTIkFRYRRxgZEjMqEVQlKxwdFi4QcWJDNygvDxQ1OSojRjc7LSFyVEwoMmNTaEk8P/xAAaAQEBAQEBAQEAAAAAAAAAAAAAAQIDBAUG/8QALhEBAQACAQQCAgIBBAMAAwEAAAECERIDITFRE0EEYRQiMkJScZEjgaEkseHw/9oADAMBAAIRAxEAPwDLipAU8VLFfpNvhaQ20YqzFGKmzSIFMCninioukcUYqeKMUEMUYqWKMUEcUsVPFAFBDFGKnijFEV4oxU8UYqioijFWYpYoIYoxU8UYoiGKRFWYoIqivFGKnijFBWRSxVmKWKqKyKWKsxSIoK8U6kRSxVEcUEVLFGKghijFTxRiqiGKWKsxSoIYpYqeKMUEMUsVPFKgjilirMUsUEMUsVPFGKCGKMVPFPFVFeKMVPFBFBDFGKlijFBHFGKnijFVNIYp4qVGKio4pYqdFEVkUYqeKWKppHFLFTxRihpDFGKniiiaQAxQRU6WKGkcUYqeKMUXSGKeKlijFDRYpgUYp4oaLFGKliigWKWKlTxRUAKkBTxTqBYpYqVFUQIpbasxSxRENtGKsxRiioAU8VLFPFQQxRip4oxQQxQBU8UYqohijFTxTxRVeKNtWYoxUFe2jbVmKMVTSGKMVPFGKIhtp4qeKMUVHFLbVmKMVNmkMU8VPFLFDSOKeKlinighijFTxTxUVDFPFSxTxQQxRip4oxTYhtoAqeKMUEQKkBTxTxRSxRininighinipYoxUEcUYqWKeKCGKMVMCmBQQxRip4oxQRxTxUgKeKioYpgVPFGKKiBTxUgKKCGKeKlijFBHFGKnijFBDFLFWYpYoqvFLFW7aRWgqIpYqwrSxQQxRip4oxRNIYp4pmjFBHFLFTxSIoqBFLFTxSxVRAiokVZSNE0txTAop4rDQxRininUVGninijFAUU6KIjijFSxRigjijFSxSxQLFFOjFBGlUsUYqiOKWKnilighinipYoxREcUVLFKqI0Yp4oxQRIpVI0URDFIip0iKojikRUsUsVRGinijFELFKpYoxQRpVLFKgjRUsUsUESKMVLFI1QqVSoxUEaMU8UYqoWKMU8UYoFSNSxQRQRop4oxQFFOjFAsUU6KqI4oxTooI4oxUsUYoI4oxUsUUEcUqkRRigjijFSxRigjijFSxRigWKeKKKAxRinRQKjFOnQLFFOjFAUYp4p0EaMVLFFFLFGKdPFERxTxTooFijFPFPFBHFGKlijFBHFPFSxRigjijFSxRigjigCp4oxRUcUYqWKYFBArRirMUsVBDFGKlijFEKininiilRinToI4p4p0YoFRinTxUUqMU8UUCxTop4oI08UYpigKYFGKeKBYop08UVGniniigQFPFPFGKgWKeKdFAgKMU6dAsU8UwKdFKjFPFAooxRininioI4oxUsUYoFijFPFPFFQxRU8UYoI4pYqeKRoIEVHFWGliiIYpEVPFIighigCpYoxQRxSxUsUsUEcUjUyKiRQQIpYqeKWKqLcU8U6eKw0WKMU6KBYop0UBRSNMUBRRRRBSpmjFAqKKKBUU6KBUU6KoWKMU6DRETSqRqJoClinTqiOKWKlSxQRoNSpUECKMVLFGKqIYpYqWKYFBDFFSxRiqiOKWKlilQRxRUsUsUVGimRRiiI0YqWKMVRGjFOigjininijFQLFLFSoxQRxRUsUsVUKlUqWKBU6KKApYp08UEaMVLFLFAsUqlijFBGjFSxSqoWKKdPFBGipYoxQRoqWKMUQsUU6MUBRTxRRSxRUsUYoFToxTxQLFGKdFFAFGKYp4oiOKKlijFAqMU8UUBRiinQKjFOniilRTxRipsKniniigMUU6KApEVLFGKioUYqWKMVURxRip4pYoFijFSxRQRxTxTxRioFRTxTopCjFPFGKBUYp4oxQLFPFPFGKAxRToxRSxTxRRioCnRRVBTooqAoxTpgUEcU8U8U8UCFMUYp0UYop0VFFFFOgKKKKKKdFFAUqdFQKlTooI0YpmiqImlipUYoIYoxUsUUEMUsVPFIiiVDFIip4pEUEMUYqRFIignToorKinRRQFFFOoFijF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PFPFAqKdFFKnRToFinRinQKjFOjFQFFOigVFFOgKKKdFRoxUqKBYpiiigdKnRUUqKdFUKinRQFFFOgVKnRQKinRQLFPFFOoFRTooFRRRQFFFFA6VOigVFPFLFAqKdKgKVOlQI1E1I0qCvFGKlijFRUadGKeKiFTxQBToFijFOjFAUqdGKCNAp4oq7CxRTxRQKjFPFFBGipEUsURGipEUsUCoooqgooxToFRTpUQUqdKgKKdFULFFOigjRinRQLFFOjFAqDTpEUCop4oxVCpYp4ooFRTp4ohUUYp0CooooCiiiqClTooFijFOigWKRFSoxREcU8VLFGKCOKeKeKdBGinRQKlUsUqBYop0VREimKdFAUUUUQUYop0CxRTooFiininigVFOiopUxRRigVFSxRQKinijFAUUU6BUU8UYoFRTxRigWKMVKigWKdFAoCinRUUqdFOgMUU6KBU6KKiiinRQKnRToFRTooCiiigKKKeKKVOiigKdFAoClUqKCNPFOiilRinTqBUUUUBRRRQFFOigVGKdFAsUU6MUCop06BUqlSoFRTooFRinRQKinilQFFFOilSp0UEcUYp0UETSxUsUYoiuiniisqVGKdFAqeKKdAqKKdEKiiigKVOniio4op0URGnRiigRop0VQqKdKgVGKdFEKinSqhUUUUBSp0UCooooCiiiiFRTxRVCooooCiiigKKKKIVFFFAUUUVQUUUqB0UqdAUUUUBRRRVQUUUVFFOiiqCiigVEOlRTopUU6VVBSp0GgjToooCinRQRxRUsUUCp0CnQKiinQKnRRQFGKKdAqKkBRiilRTooDFLFSxRQRop0UBRRTohUU8UUCopinRURTxTooDFFOioFinTooCinRiopUU6KAooooCjFOigKKeKKKVFOigVMUUAUBRTp4oI06dFAUUUVAUUUUBRRRRRSp0qApiimKBUU6KBU6KKAoxRTqBUU6KKVFFOiEaAKdFAqKdFFKlTooFRRRQFFPFKgVFOigjRToNBVRToqBUU8UCgKKdFAqKdFAqKeKdBGiniigVFOlRCoxTooI0VKlQFI06KCNFOiqFRTooiOKKlSoFRTpUCNKpUqoVOiigKKKdVCxSxUqKCOKKlSoI0U6KBUYqVKiClUqVULFLFSooFRinToFikalikRQRop4ooFToooCiinVQqKdFQFFFPFAsUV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") center/cover no-repeat;
    filter:blur(4px);
    opacity:1;
    pointer-events:none;
}
#slide-auth::after{
    content:'';
    display:block !important;
    position:absolute;
    inset:0;
    width:auto;
    height:auto;
    z-index:0;
    border:none;
    border-radius:0;
    box-shadow:none;
    background:rgba(255,255,255,0.15);
    pointer-events:none;
}

/* dashed guide line beside the photo is back */
.card-photo-line{
    display:block !important;
}
.card-photo-line path.edge-dash{
    stroke:rgba(43,111,159,0.45);
}

/* Fix header alignment */
#slide-auth .topbar {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
}

/* Make logo and text consistent */
#slide-auth .brand {
    display: flex;
    align-items: center;
    gap: 10px;
}

#slide-auth .brand img {
    width: 46px;
    height: 46px;
    object-fit: contain;
}

#slide-auth .brand span {
    font-size: 18px;
    font-weight: 700;
}

/* Align navigation */
#slide-auth .topnav {
    display: flex;
    align-items: center;
    gap: 6px;
}

/* Move login heading upward */
#slide-auth .pane {
    justify-content: flex-start;
}

#slide-auth .fhead {
    margin-bottom: 18px;
}

#slide-auth .fhead h3 {
    font-size: 36px;
    line-height: 1.2;
    margin: 0;
}

/* Google and Admin buttons */
#slide-auth .socials,
#slide-auth .socials:has(.admin),
#slide-auth .socials:not(:has(.admin)) {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    width: 100%;
    margin-top: 12px;
}

#slide-auth .socials:not(:has(.admin)) {
    grid-template-columns: 1fr;
}

#slide-auth .soc {
    width: 100%;
    min-height: 44px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 8px 12px;
    text-align: center;
}

/* Responsive header */
@media (max-width: 480px) {
    #slide-auth .topbar {
        flex-wrap: wrap;
    }

    #slide-auth .brand img {
        width: 38px;
        height: 38px;
    }

    #slide-auth .brand span {
        font-size: 16px;
    }

    #slide-auth .fhead h3 {
        font-size: 30px;
    }
}

</style>
</head>
 
<body>
 
<!-- wavy shape used to cut the photo -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <defs>
        <clipPath id="blobClip" clipPathUnits="objectBoundingBox">
            <path d="M1,0 H0.90 C0.80,0 0.64,0.05 0.65,0.22 C0.66,0.34 0.80,0.34 0.79,0.50 C0.78,0.66 0.62,0.74 0.56,1 H1 Z"/>
        </clipPath>
    </defs>
</svg>
 
<div class="scene">
<div class="slides <?php echo $showIntro ? '' : 'show-auth'; ?>" id="slides">
 
    <!-- SLIDE 1 - STOREFRONT (browse products before logging in) -->
    <div class="slide" id="slide-intro">
        <div class="zst-scroll">
            <?php
            $sf_prefix = "../";
            $sf_mode = 'guest';
            $sf_product_href_prefix = "../user/browse/farm_view.php?farm_id=";
            $sf_login_href = null;
            $sf_login_onclick = "goToAuth()";
            $sf_register_href = null;
            $sf_register_onclick = "goToRegister()";
            include("../includes/storefront.php");
            ?>
        </div>
    </div>
 
    <!-- SLIDE 2 - AUTH CARD -->
    <div class="slide" id="slide-auth">
 
 
        <div class="auth-card">
 
            <!-- photo with wavy edge -->
            <div class="card-photo">
                <div class="card-photo-img"><div class="card-photo-pic"></div></div>
                <svg class="card-photo-line" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <path class="edge-glow" d="M90,0 C80,0 64,5 65,22 C66,34 80,34 79,50 C78,66 62,74 56,100"/>
                    <path class="edge-dash" d="M82.5,0 C72.5,0 56.5,5 57.5,22 C58.5,34 72.5,34 71.5,50 C70.5,66 56,75 51,100"/>
                </svg>            </div>
 
            <div class="deco-dots"></div>
 
            <div class="card-main">
 
                <div class="topbar">
                    <div class="brand">
                        <img src="../assets/css/img/logoo.png" alt="Salt Farm">
                        <span>Salt Farm</span>
                    </div>
 
                    <div class="topnav">
                        <button type="button" class="navlink" onclick="goToIntro()">Home</button>
                        <button type="button" class="tab <?php echo $activeForm==='login'?'active':'';?>" id="loginTab" onclick="switchTab('login')">Log In</button>
                        <button type="button" class="tab <?php echo $activeForm==='register'?'active':'';?>" id="regTab" onclick="switchTab('register')">Sign Up</button>
                    </div>
                </div>
 
                <div class="forms-wrap">
                    <div class="slider" id="slider">
 
                        <!-- LOGIN PANE -->
                        <div class="pane">
                            <div class="fhead">
                                <h3>Log in<span class="dot">.</span></h3>
                                <p class="fsub">Welcome back! Sign in to continue.</p>
                            </div>
 
                            <form method="POST" autocomplete="on">
                                <?php if($oauth_label): ?>
                                    <div class="alert ai">
                                        <i class="bi bi-info-circle"></i>
                                        <span><?= htmlspecialchars($oauth_label) ?> sign-in unavailable. Use email instead.</span>
                                    </div>
                                <?php endif; ?>
 
                                <?php if($error && isset($_POST['login'])): ?>
                                    <div class="alert ae"><?= htmlspecialchars($error) ?></div>
                                <?php endif; ?>
 
                                <?php if($success): ?>
                                    <div class="alert as"><?= htmlspecialchars($success) ?></div>
                                <?php endif; ?>
 
                                <div class="fgroup">
                                    <div class="field">
                                        <div class="fcol">
                                            <span class="flabel">Email<span class="required-mark">*</span></span>
                                            <input type="email" name="login_email" required>
                                        </div>
                                        <i class="bi bi-envelope"></i>
                                    </div>
                                </div>
 
                                <div class="fgroup">
                                    <div class="field">
                                        <div class="fcol">
                                            <span class="flabel">Password<span class="required-mark">*</span></span>
                                            <input type="password" name="login_password" required id="lpw">
                                        </div>
                                        <button type="button" class="tpw" onclick="togglePw('lpw',this)" aria-label="Toggle password visibility">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>
 
                               
 
                                <div class="frow">
                                    <label class="remember">
                                        <input type="checkbox" name="remember_me">
                                        <span>Remember me</span>
                                    </label>
 
                                    <a href="#" class="flink">Forgot password?</a>
                                </div>
 
                                <button type="submit" name="login" class="btn">
                                    <span>Log In</span> <i class="bi bi-arrow-right"></i>
                                </button>
 
                                <div class="div">or continue with</div>
 
                                <div class="socials">
                                    <a class="soc" href="login.php?oauth=google" aria-label="Continue with Google"><i class="bi bi-google"></i><span>Google</span></a>
                                    <a class="soc admin" href="admin_login.php" aria-label="Admin login"><span>Admin</span></a>
                                </div>
                            </form>
                        </div>
 
                        <!-- REGISTER PANE -->
                        <div class="pane">
                            <div class="fhead">
                                <h3>Sign up<span class="dot">.</span></h3>
                            </div>
 
                            <form method="POST" autocomplete="on">
                                <?php if($error && isset($_POST['register'])): ?>
                                    <div class="alert ae"><?= htmlspecialchars($error) ?></div>
                                <?php endif; ?>
 
                                <div class="fgroup frow2">
                                    <div class="field">
                                        <div class="fcol">
                                            <span class="flabel">First name<span class="required-mark">*</span></span>
                                            <input type="text" name="register_first_name" required>
                                        </div>
                                    </div>
                                    <div class="field">
                                        <div class="fcol">
                                            <span class="flabel">Last name<span class="required-mark">*</span></span>
                                            <input type="text" name="register_last_name" required>
                                        </div>
                                    </div>
                                </div>
 
                                <div class="fgroup">
                                    <div class="field">
                                        <div class="fcol">
                                            <span class="flabel">Middle name <span class="opt">(optional)</span></span>
                                            <input type="text" name="register_middle_name">
                                        </div>
                                        <i class="bi bi-person"></i>
                                    </div>
                                </div>
 
                                <div class="fgroup">
                                    <div class="field">
                                        <div class="fcol">
                                            <span class="flabel">Email<span class="required-mark">*</span></span>
                                            <input type="email" name="register_email" required>
                                        </div>
                                        <i class="bi bi-envelope"></i>
                                    </div>
                                </div>
 
                                <div class="fgroup">
                                    <div class="field">
                                        <div class="fcol">
                                            <span class="flabel">Password<span class="required-mark">*</span></span>
                                            <input type="password" name="register_password" required id="rpw">
                                        </div>
                                        <button type="button" class="tpw" onclick="togglePw('rpw',this)" aria-label="Toggle password visibility">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="fgroup">
                                    <div class="field">
                                        <div class="fcol">

                                             <span class="flabel">Confirm Password<span class="required-mark">*</span></span>
                                            <input type="password"name="register_confirm_password"id="rcpw"minlength="8"autocomplete="new-password"required>
                                        </div>
                                    </div>
                                </div>
 
                                <div style="height:6px"></div>
 
                                <button type="submit" name="register" class="btn">
                                    <span>Create account</span> <i class="bi bi-arrow-right"></i>
                                </button>
 
                                <div class="div">or</div>
 
                                <div class="socials">
                                    <a class="soc" href="login.php?oauth=google" aria-label="Continue with Google"><i class="bi bi-google"></i><span>Continue with Google</span></a>
                                </div>
                            </form>
                        </div>
 
                    </div>
                </div>
 
            </div>
        </div>
    </div>
 
</div>
</div>
 
<script>
const slides   = document.getElementById('slides');
const slider   = document.getElementById('slider');
const loginTab = document.getElementById('loginTab');
const regTab   = document.getElementById('regTab');
const panes    = document.querySelectorAll('.pane');
 
function replayPane(){
    panes.forEach((p, i) => {
        p.classList.remove('play');
        if (i === cur) {
            void p.offsetWidth;
            p.classList.add('play');
        }
    });
}
let cur = <?php echo $activeForm==='register'?1:0; ?>;
 
function goToAuth(){
    slides.classList.add('show-auth');
    setTimeout(replayPane, 350);
}
 
function goToIntro(){
    slides.classList.remove('show-auth');
}
 
function goToRegister(){
    goToAuth();
    switchTab('register');
}
 
function switchTab(tab){
    cur = tab === 'register' ? 1 : 0;
    slider.style.transform = `translateX(-${cur * 100}%)`;
    loginTab.classList.toggle('active', cur === 0);
    regTab.classList.toggle('active', cur === 1);
    replayPane();
}
 
function togglePw(id, btn){
    const inp  = document.getElementById(id);
    const icon = btn.querySelector('i');
    const show = inp.type === 'password';
 
    inp.type = show ? 'text' : 'password';
    icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
}
 
slider.style.transition = 'none';
slider.style.transform = `translateX(-${cur * 100}%)`;
requestAnimationFrame(() => requestAnimationFrame(() => {
    slider.style.transition = '';
}));
replayPane();
</script>
 
</body>
</html>
 
