/* ==========================================================
   Practical Assessment System (PAS ERP)
   Admin Dashboard
   dashboard.css
========================================================== */

/* Google Font */
@import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

/* ==========================================================
   ROOT VARIABLES
========================================================== */

:root{

    /* Light Theme */

    --primary:#002147;          /* Oxford Blue */
    --primary-light:#0A4DA3;
    --secondary:#4F9DFF;

    --success:#10B981;
    --warning:#F59E0B;
    --danger:#EF4444;
    --purple:#7C3AED;

    --background:#F4F8FC;
    --card:#FFFFFF;

    --text:#1F2937;
    --text-light:#6B7280;

    --border:#E5E7EB;

    --shadow:0 10px 30px rgba(0,0,0,.08);

    --radius:18px;

    --sidebar-width:270px;

}

/* ==========================================================
   DARK THEME
========================================================== */

body.dark-theme{

    --primary:#4169E1;      /* Royal Blue */

    --primary-light:#5B7FFF;

    --secondary:#9CB8FF;

    --background:#0B1220;

    --card:#172033;

    --text:#F8FAFC;

    --text-light:#CBD5E1;

    --border:#243046;

}

/* ==========================================================
   DARK THEME FORM ELEMENTS
========================================================== */

body.dark-theme input,
body.dark-theme textarea,
body.dark-theme select,
body.dark-theme option {

    background-color:var(--card);

    color:var(--text);

    border-color:var(--border);

}

body.dark-theme input::placeholder,
body.dark-theme textarea::placeholder {

    color:var(--text-light);

}

body.dark-theme input:focus,
body.dark-theme textarea:focus,
body.dark-theme select:focus {

    border-color:var(--primary);

    background-color:var(--card);

    color:var(--text);

    outline:none;

    box-shadow:0 0 0 3px rgba(65, 105, 225, 0.1);

}

body.dark-theme label,
body.dark-theme span,
body.dark-theme p {

    color:var(--text);

}

body.dark-theme button {

    color:var(--text);

}

body.dark-theme .form-group,
body.dark-theme .form-section {

    color:var(--text);

}

body.dark-theme .form-group input,
body.dark-theme .form-group select,
body.dark-theme .form-group textarea {

    background:var(--card) !important;

    color:var(--text) !important;

    border:1px solid var(--border) !important;

}

body.dark-theme .form-group input::placeholder {

    color:var(--text-light) !important;

}

body.dark-theme .form-group input:focus,
body.dark-theme .form-group select:focus,
body.dark-theme .form-group textarea:focus {

    background:var(--card) !important;

    color:var(--text) !important;

    border-color:var(--primary) !important;

    box-shadow:0 0 0 3px rgba(65, 105, 225, 0.1) !important;

}

body.dark-theme .erp-form-card {

    background:var(--background);

    border:1px solid var(--border);

}

body.dark-theme .form-section h2,
body.dark-theme .form-section label,
body.dark-theme .form-group label {

    color:var(--text) !important;

}

/* ==========================================================
   RESET
========================================================== */

*{

    margin:0;

    padding:0;

    box-sizing:border-box;

}

html{

    scroll-behavior:smooth;

}

body{

    font-family:'Poppins',sans-serif;

    background:var(--background);

    color:var(--text);

    overflow:hidden;

}

/* ==========================================================
   LAYOUT
========================================================== */

.dashboard-container{

    display:flex;

    width:100%;

    height:100vh;

}

/* ==========================================================
   SIDEBAR
========================================================== */

.sidebar{

    width:var(--sidebar-width);

    height:100vh;

    background:var(--primary);

    color:#fff;

    position:fixed;

    top:0;

    left:0;

    display:flex;

    flex-direction:column;

    overflow:hidden;

    z-index:1000;

}

/* ==========================================================
   LOGO
========================================================== */

.sidebar-logo{

    display:flex;

    align-items:center;

    gap:15px;

    min-height:90px;

    padding:20px;

    border-bottom:1px solid rgba(255,255,255,.15);

}

.sidebar-logo img{

    width:58px;

    height:58px;

    object-fit:contain;

    flex-shrink:0;

    display:block;

}

.logo-text h2{

    font-size:21px;

    font-weight:700;

    color:#fff;

}

.logo-text p{

    font-size:12px;

    opacity:.8;

}

/* ==========================================================
   MENU
========================================================== */

.sidebar-menu{

    flex:1;

    overflow-y:auto;

    overflow-x:hidden;

    padding-top:15px;

    padding-bottom:20px;

}

/* Scrollbar */

.sidebar-menu::-webkit-scrollbar{

    width:6px;

}

.sidebar-menu::-webkit-scrollbar-thumb{

    background:rgba(255,255,255,.25);

    border-radius:20px;

}

.sidebar-menu a{

    display:flex;

    align-items:center;

    gap:15px;

    text-decoration:none;

    color:#fff;

    padding:15px 24px;

    margin:4px 0;

    font-size:15px;

    font-weight:500;

    transition:.30s;

}

.sidebar-menu a i{

    font-size:20px;

    width:24px;

    text-align:center;

}

.sidebar-menu a:hover{

    background:rgba(255,255,255,.10);

}

.sidebar-menu a.active{

    background:#fff;

    color:var(--primary);

    border-radius:0 35px 35px 0;

    margin-right:15px;

}

.sidebar-menu a.active i{

    color:var(--primary);

}

/* ==========================================================
   MAIN CONTENT
========================================================== */

.main-content{

    margin-left:var(--sidebar-width);

    width:calc(100% - var(--sidebar-width));

    height:100vh;

    display:flex;

    flex-direction:column;

    overflow-y:auto;

    overflow-x:hidden;

    background:var(--background);

}

/* ==========================================================
   NAVBAR
========================================================== */

.top-navbar{

    height:82px;

    background:var(--card);

    display:flex;

    justify-content:space-between;

    align-items:center;

    padding:0 30px;

    border-bottom:1px solid var(--border);

    box-shadow:0 3px 12px rgba(0,0,0,.03);

    flex-shrink:0;

    z-index:100;

}

/* Left */

.navbar-left{

    display:flex;

    align-items:center;

    gap:8px;

}

.page-title h3{

    font-size:18px;

    font-weight:600;

    color: var(--text);

}

.page-title p{

    font-size:13px;

    color:var(--text-light);

}

/* Right */

.navbar-right{

    display:flex;

    align-items:center;

    gap:22px;

}
/* ==========================================================
   MENU BUTTON
========================================================== */

.menu-btn{

    width:48px;

    height:48px;

    border:none;

    border-radius:14px;

    background:var(--background);

    cursor:pointer;

    transition:.3s;

}

.menu-btn i{

    font-size:24px;

    color:var(--primary);

}

.menu-btn:hover{

    background:var(--primary);

}

.menu-btn:hover i{

    color:#fff;

}

/* ==========================
   Theme Button
========================== */

.theme-btn{

    width:46px;
    height:46px;

    border:none;
    border-radius:14px;

    background:var(--background);

    display:flex;
    align-items:center;
    justify-content:center;

    cursor:pointer;
    transition:.3s;
}

.theme-btn i{

    font-size:20px;
    color:var(--primary);
}

.theme-btn:hover{

    background:var(--primary);
}

.theme-btn:hover i{

    color:#fff;
}
/* ==========================================================
   ADMIN PROFILE
========================================================== */

.admin-profile{
    display:flex;
    align-items:center;
    gap:12px;
    cursor:pointer;
}

.profile-avatar{
    width:48px;
    height:48px;
    border-radius:50%;
    background:var(--primary);
    color:#fff;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:20px;
    font-weight:700;
    overflow:hidden;
    flex-shrink:0;
}

.profile-avatar img{
    width:100%;
    height:100%;
    object-fit:cover;
    border-radius:50%;
}

.profile-info h4{
    font-size:16px;
    font-weight:600;
    margin:0;
}

.profile-info small{
    font-size:13px;
    color:var(--text-light);
}
/* ==========================================
   Welcome Card
========================================== */

.welcome-card{

    background: linear-gradient(135deg, var(--primary), var(--primary-light));

    color: #fff;

    border-radius: 20px;

    padding: 35px;

    margin-bottom: 30px;

    box-shadow: var(--shadow);

}

.welcome-card h1{

    color: #fff;

    font-size: 34px;

    font-weight: 700;

    margin-bottom: 10px;

}

.welcome-card p{

    color: rgba(255,255,255,.9);

    font-size: 16px;

}

/* ==========================================================
   STATISTICS GRID
========================================================== */

.stats-grid{

    display:grid;

    grid-template-columns:repeat(auto-fit,minmax(260px,1fr));

    gap:25px;

}

.stat-card{

    background:var(--card);

    border-radius:18px;

    padding:25px;

    box-shadow:var(--shadow);

    transition:.35s ease;

    position:relative;

    overflow:hidden;

    border-top:5px solid var(--primary);

}

.stat-card:hover{

    transform:translateY(-8px);

    box-shadow:0 15px 35px rgba(0,0,0,.12);

}

.stat-card h3{

    font-size:15px;

    font-weight:500;

    color:var(--text-light);

    margin-top:15px;

    margin-bottom:8px;

}

.stat-card h2{

    font-size:34px;

    font-weight:700;

    color:var(--text);

}


/* ==========================================================
   COLORED ICON
========================================================== */

.stat-header{

    display:flex;

    justify-content:space-between;

    align-items:flex-start;

}

.stat-icon{

    width:60px;

    height:60px;

    border-radius:16px;

    display:flex;

    align-items:center;

    justify-content:center;

    margin-bottom:18px;

    flex-shrink:0;

}

.stat-icon i{

    display:flex !important;

    align-items:center;

    justify-content:center;

    width:100%;

    height:100%;

    position:static !important;

    opacity:1 !important;

    color:#fff !important;

    font-size:28px !important;

}
.stat-icon.blue{

    background:#2563EB;

}

.stat-icon.green{

    background:#10B981;

}

.stat-icon.orange{

    background:#F59E0B;

}

.stat-icon.red{

    background:#EF4444;

}

.stat-icon.purple{

    background:#7C3AED;

}
/* ==========================================================
   COLORED STAT CARDS
========================================================== */

.stat-card.students{

    border-top:5px solid #2563EB;

}

.stat-card.students i{

    color:#2563EB;

}

.stat-card.faculty{

    border-top:5px solid #10B981;

}

.stat-card.faculty i{

    color:#10B981;

}

.stat-card.practicals{

    border-top:5px solid #F59E0B;

}

.stat-card.practicals i{

    color:#F59E0B;

}

.stat-card.assessments{

    border-top:5px solid #EF4444;

}

.stat-card.assessments i{

    color:#EF4444;

}

.stat-card.attendance{

    border-top:5px solid #7C3AED;

}

.stat-card.attendance i{

    color:#7C3AED;

}

/* ==========================================================
   CARD HOVER EFFECT
========================================================== */

.stat-card::before{

    content:"";

    position:absolute;

    left:0;

    top:0;

    width:100%;

    height:5px;

    background:linear-gradient(90deg,var(--primary),var(--primary-light));

    transform:scaleX(0);

    transition:.4s;

    transform-origin:left;

}

.stat-card:hover::before{

    transform:scaleX(1);

}

.stat-card:hover{

    box-shadow:0 20px 45px rgba(0,0,0,.12);

}

/* ==========================================================
   COMMON BUTTON STYLE
========================================================== */

.btn{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    padding:12px 22px;

    border:none;

    border-radius:12px;

    background:var(--primary);

    color:#fff;

    text-decoration:none;

    cursor:pointer;

    transition:.3s;

    font-weight:600;

}

.btn:hover{

    background:var(--primary-light);

    transform:translateY(-2px);

}

/* ==========================================================
   COMMON CARD
========================================================== */

.card{

    background:var(--card);

    border-radius:18px;

    padding:25px;

    box-shadow:var(--shadow);

}

/* ==========================================================
   SECTION TITLE
========================================================== */

.section-title{

    display:flex;

    justify-content:space-between;

    align-items:center;

    margin-bottom:20px;

}

.section-title h2{

    font-size:22px;

    font-weight:700;

}

.section-title p{

    color:var(--text-light);

    font-size:14px;

}

/* ==========================================================
   ANIMATIONS
========================================================== */

@keyframes fadeUp{

    from{

        opacity:0;

        transform:translateY(25px);

    }

    to{

        opacity:1;

        transform:translateY(0);

    }

}

.welcome-card{

    animation:fadeUp .6s ease;

}

.stat-card{

    animation:fadeUp .7s ease;

}
/* ==========================================================
   ANIMATIONS
========================================================== */

@keyframes fadeUp{

    from{

        opacity:0;

        transform:translateY(25px);

    }

    to{

        opacity:1;

        transform:translateY(0);

    }

}

.welcome-card{

    animation:fadeUp .6s ease;

}

.stat-card{

    animation:fadeUp .7s ease;

}

/* ==========================================================
   SIDEBAR TOGGLE
========================================================== */

.sidebar{
    transition: transform .35s ease;
}

.sidebar.closed{
    transform: translateX(-100%);
}

.main-content{
    transition: margin-left .35s ease, width .35s ease;
}

.main-content.full{
    margin-left: 0;
    width: 100%;
}

/* ==========================================================
   RESPONSIVE DESIGN
========================================================== */

@media(max-width:1200px){

    .stats-grid{

        grid-template-columns:repeat(2,1fr);

    }

}

/* ==========================================================
   RESPONSIVE DESIGN
========================================================== */

@media(max-width:1200px){

    .stats-grid{

        grid-template-columns:repeat(2,1fr);

    }

}

@media(max-width:992px){

    .sidebar{

        width:90px;

    }

    .logo-text{

        display:none;

    }

    .sidebar-menu a span{

        display:none;

    }

    

}

@media(max-width:768px){

    .top-navbar{

        padding:15px;

        flex-wrap:wrap;

        height:auto;

    }

    .stats-grid{

        grid-template-columns:1fr;

    }

    

       .dashboard-content{

    padding:30px;

    flex:1;

}

    

    .welcome-card h1{

        font-size:28px;

    }

}

@media(max-width:576px){

    .navbar-right{

        gap:12px;

    }

    .profile-info{

        display:none;

    }

}
/* ==========================================
   Today's Practical Status
========================================== */

.today-status-card{

    width:380px;

    background:var(--card);

    border-radius:18px;

    padding:25px;

    margin-top:30px;

    box-shadow:var(--shadow);

    border-top:5px solid var(--primary);

    animation:fadeUp .7s ease;

}

.today-status-card h2{

    font-size:22px;

    margin-bottom:25px;

    color:var(--text);

}

.today-header{

    display:flex;

    justify-content:space-between;

    align-items:center;

}

.today-date{

    display:none;

}

.status-row{

    display:flex;

    justify-content:space-between;

    align-items:center;

    padding:14px 0;

    border-bottom:1px solid var(--border);

}

.status-row:last-child{

    border-bottom:none;

}

.status-row span{

    display:flex;

    align-items:center;

    gap:10px;

    font-size:15px;

    color:var(--text);

}

.status-row strong{

    font-size:18px;

}

.text-blue{

    color:#2563EB;

}

.text-green{

    color:#10B981;

}

.text-orange{

    color:#F59E0B;

}

.text-red{

    color:#EF4444;

}

.completion{

    margin-top:25px;

}

.completion-header{

    display:flex;

    justify-content:space-between;

    margin-bottom:12px;

    font-weight:600;

}

.progress-bar{

    width:100%;

    height:12px;

    background:#E5E7EB;

    border-radius:30px;

    overflow:hidden;

}

.progress-fill{

    height:100%;

    background:linear-gradient(90deg,#10B981,#34D399);

    border-radius:30px;

    transition:width .5s ease;

}
/* ==========================================
   Dashboard Bottom Section
========================================== */

.dashboard-bottom{
    display:flex;
    gap:25px;
    margin-top:30px;
    align-items:stretch;
}
.today-status-card{
    flex:2;
    background:var(--card);
    border-radius:18px;
    padding:25px;
    box-shadow:var(--shadow);
    transition:.35s;
}
.recent-card{
    flex:1;
    background:var(--card);
    border-radius:18px;
    padding:25px;
    box-shadow:var(--shadow);
    transition:.35s;
}
.today-status-card:hover,
.recent-card:hover{
    transform:translateY(-8px);
    box-shadow:0 20px 45px rgba(0,0,0,.12);
}

.recent-header{
    margin-bottom:20px;
}

.recent-header h2{
    font-size:22px;
    font-weight:700;
    color:var(--text);
}

.activity-item{
    display:flex;
    gap:15px;
    align-items:flex-start;
    padding:15px 0;
    border-bottom:1px solid var(--border);
}

.activity-item:last-child{
    border-bottom:none;
}

.activity-item i{
    font-size:22px;
    color:var(--primary);
    min-width:25px;
}

.activity-item h4{
    font-size:15px;
    margin-bottom:4px;
    color:var(--text);
}

.activity-item p{
    font-size:13px;
    color:var(--text-light);
}
/*=========================================
        Student Management Cards
=========================================*/

.student-grid{

    display:grid;

    grid-template-columns:repeat(auto-fit,minmax(250px,1fr));

    gap:25px;

    margin-top:30px;

}

.student-card{

    background:var(--card);

    border-radius:20px;

    padding:30px;

    text-decoration:none;

    color:var(--text);

    box-shadow:var(--shadow);

    transition:.35s;

    position:relative;

    overflow:hidden;

    border-top:5px solid var(--primary);

}

.student-card:hover{

    transform:translateY(-8px);

    box-shadow:0 20px 45px rgba(0,0,0,.12);

}

.student-card i{

    font-size:42px;

    color:var(--primary);

    margin-bottom:18px;

    display:block;

}

.student-card h3{

    font-size:22px;

    margin-bottom:10px;

}

.student-card p{

    color:var(--text-light);

    line-height:1.6;

}
/* ==========================================
   ERP Add Student Form
========================================== */

.erp-form-card{
    width:100%;
    margin-top:30px;
    background:var(--card);
    border-radius:20px;
    padding:35px;
    box-shadow:var(--shadow);
}

.form-section{
    margin-bottom:35px;
}

.form-section h2{
    display:flex;
    align-items:center;
    gap:10px;
    color:var(--primary);
    font-size:24px;
    margin-bottom:25px;
    padding-bottom:10px;
    border-bottom:2px solid var(--border);
}

.form-grid{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:25px;
}

.form-group{
    display:flex;
    flex-direction:column;
}

.form-group label{
    margin-bottom:8px;
    font-weight:600;
    color:var(--text);
}

.form-group input,
.form-group select,
.form-group textarea{

    padding:12px 15px;

    border:1px solid var(--border);

    border-radius:10px;

    background:var(--card);

    color:var(--text);

    font-size:15px;

    transition:.3s;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus{

    outline:none;

    border-color:var(--primary);
}

.photo-upload{

    margin-top:25px;
}

.photo-upload input{

    width:100%;
    padding:12px;
}

.full-width{

    grid-column:1/-1;
}

@media(max-width:992px){

    .form-grid{

        grid-template-columns:repeat(2,1fr);
    }
}

@media(max-width:650px){

    .form-grid{

        grid-template-columns:1fr;
    }
}

/* ==========================================
   Form Buttons
========================================== */

.button-group{
    width:100%;
    display:flex;
    justify-content:center;
    align-items:center;
    gap:20px;
    margin-top:40px;
}

button.save-btn{

    background:#0d3b78 !important;
    color:#fff !important;

    border:none !important;

    padding:14px 35px !important;

    border-radius:10px !important;

    font-size:16px !important;

    font-weight:600 !important;

    cursor:pointer;

    display:flex;

    align-items:center;

    gap:8px;

    transition:.3s;
}

button.save-btn:hover{

    background:#0a2f61 !important;

    transform:translateY(-3px);

}

button.reset-btn{

    background:#6c757d !important;

    color:#fff !important;

    border:none !important;

    padding:14px 35px !important;

    border-radius:10px !important;

    font-size:16px !important;

    font-weight:600 !important;

    cursor:pointer;

    display:flex;

    align-items:center;

    gap:8px;

    transition:.3s;
}

button.reset-btn:hover{

    background:#5a6268 !important;

    transform:translateY(-3px);

}
/* ==========================================
   Student Attendance Page
========================================== */

.attendance-filter{

    display:flex;

    gap:20px;

    align-items:center;

    margin:25px 0;

    flex-wrap:wrap;

}

.attendance-filter select{

    min-width:220px;

    padding:12px 18px;

    border:1px solid var(--border);

    border-radius:12px;

    background:var(--card);

    color:var(--text);

    font-size:15px;

    outline:none;

}

.attendance-filter .btn{

    padding:12px 28px;

}
/* ==========================================
   Student Details
========================================== */

.student-details{

    display:flex;

    justify-content:space-between;

    align-items:center;

    flex-wrap:wrap;

    gap:20px;

    background:var(--card);

    padding:20px 25px;

    border-radius:16px;

    box-shadow:var(--shadow);

    margin-bottom:35px;

}

.student-details span{

    font-size:15px;

    color:var(--text);

}

.student-details strong{

    color:var(--primary);

}
/* ==========================================
   Attendance Header
========================================== */

.page-header{

     background:linear-gradient(135deg,var(--primary),var(--primary-light));

    color:#fff;

    border-radius:18px;

    padding:35px 30px;

    margin-bottom:25px;

}

.page-header h2{

    font-size:34px;

    margin-bottom:10px;

}

.page-header p{

    font-size:16px;

    color:rgba(255,255,255,.9);

    margin:0;

}
/* ==========================================
   Student Attendance Page
========================================== */

.attendance-filter{
    display:flex;
    align-items:center;
    gap:18px;
    margin-bottom:20px;
}

.attendance-filter select{
    width:220px;
    height:50px;
    border:1px solid var(--border);
    border-radius:12px;
    padding:0 15px;
    font-size:15px;
    background:var(--card);
    color:var(--text);
}

.student-details{
    display:flex;
    justify-content:space-between;
    align-items:center;
    background:var(--card);
    padding:18px 25px;
    border-radius:15px;
    box-shadow:var(--shadow);
    margin-bottom:35px;
    border:1px solid var(--border);
}

.student-details span{
    font-size:15px;
    color:var(--text);
}

.student-details strong{
    color:var(--primary);
}

.attendance-grid{

display:grid;

grid-template-columns:repeat(4,1fr);

gap:22px;

}
.attendance-card{

    background:var(--card);

    border-radius:18px;

    padding:18px;

    min-height:210px;

    text-decoration:none;

    color:var(--text);

    box-shadow:var(--shadow);

    border-top:5px solid var(--primary);

    transition:.3s;

    border:1px solid var(--border);

}

.attendance-card:hover{
    transform:translateY(-8px);
}

.attendance-card h3{
    font-size:20px;
    margin-bottom:8px;
}

.attendance-card p{
    color:var(--text-light);
    margin:6px 0;
}

.attendance-card h2{
    font-size:40px;
    color:var(--primary);
    margin:18px 0;
}

.attendance-card small{
    color:var(--text-light);
}

/* ==========================================
   Attendance Popup
========================================== */

.attendance-modal{

    display:none;

    position:fixed;

    top:0;
    left:0;

    width:100%;
    height:100%;

    background:rgba(0,0,0,.5);

    justify-content:center;
    align-items:center;

    z-index:9999;

}

.attendance-modal-content{

    width:750px;

    max-width:90%;

    background:var(--card);

    border-radius:18px;

    padding:30px;

    box-shadow:0 20px 50px rgba(0,0,0,.2);

    position:relative;

    border:1px solid var(--border);

}

.close-modal{

    position:absolute;

    top:15px;

    right:20px;

    font-size:30px;

    cursor:pointer;

    color:var(--text-light);

}

.close-modal:hover{

    color:red;

}

.attendance-table{

    width:100%;

    border-collapse:collapse;

    margin-top:20px;

}

.attendance-table th{

    background:var(--primary);

    color:#fff;

    padding:12px;

}

.attendance-table td{

    padding:12px;

    border-bottom:1px solid var(--border);

    text-align:center;

    color:var(--text);

}

.attendance-table tr:hover{

    background:var(--background);

}
/* =====================================================
   ATTENDANCE CARDS
===================================================== */

.attendance-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(250px,1fr));
    gap:25px;
    margin-top:30px;
}

.attendance-card{
    background:#fff;
    border-radius:18px;
    padding:25px 20px;
    text-decoration:none;
    color:#333;
    text-align:center;
    box-shadow:0 8px 20px rgba(0,0,0,.08);
    transition:.3s;
}

.attendance-card:hover{
    transform:translateY(-8px);
    box-shadow:0 12px 25px rgba(0,0,0,.15);
}

.attendance-card h3{
    font-size:20px;
    margin-bottom:8px;
}

.subject-code{
    color:#2563eb;
    font-weight:600;
    margin-bottom:8px;
}

.faculty-name{
    color:#666;
    font-size:14px;
    margin-bottom:18px;
}



/* =====================================================
   Modern Circular Progress Ring
===================================================== */

.progress-ring{

    --progress:0;

    width:110px;
    height:110px;

    margin:18px auto;

    border-radius:50%;

    display:flex;
    align-items:center;
    justify-content:center;

    background:
        conic-gradient(
            #2563eb calc(var(--progress)*1%),
            #e5e7eb 0
        );

    position:relative;

}

.progress-ring::before{

    content:"";

    position:absolute;

    width:82px;
    height:82px;

    background:var(--card);

    border-radius:50%;

}

.progress-value{

    position:relative;

    font-size:22px;

    font-weight:700;

    color:#2563eb;

    z-index:2;

}
/* ==========================================
   ALL USERS PAGE
========================================== */

.table-card{
    background: var(--card);
    border-radius: 20px;
    padding: 25px;
    box-shadow: var(--shadow);
    margin-top: 30px;
}

.table-header{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:20px;
    gap:20px;
    flex-wrap:wrap;
}

.table-header h2{
    font-size:24px;
    color:var(--primary);
    font-weight:700;
}

.search-box{
    position:relative;
}

.search-box input{
    width:280px;
    padding:12px 15px 12px 42px;
    border:1px solid var(--border);
    border-radius:12px;
    background:var(--background);
    color:var(--text);
    font-size:15px;
}

.search-box i{
    position:absolute;
    left:15px;
    top:50%;
    transform:translateY(-50%);
    color:var(--text-light);
}

.table-responsive{
    overflow-x:auto;
}

.user-table{
    width:100%;
    border-collapse:collapse;
}

.user-table thead{
    background:var(--card);
    border:1px solid var(--border);
}

.user-table th{
    padding:16px;
    text-align:left;
    font-size:14px;
    color:var(--primary);
    font-weight:700;
    border-bottom:2px solid var(--border);
}

.user-table td{
    padding:15px;
    border-bottom:1px solid var(--border);
    font-size:14px;
    color:var(--text);
}

.user-table tbody tr:hover{
    background:var(--background);
}

.status{
    padding:6px 14px;
    border-radius:20px;
    font-size:13px;
    font-weight:600;
}

.status.active{
    background:#D1FAE5;
    color:#047857;
}

.status.inactive{
    background:#FEE2E2;
    color:#B91C1C;
}

.action-btn{
    width:36px;
    height:36px;
    border:none;
    border-radius:10px;
    cursor:pointer;
    margin-right:6px;
    transition:.3s;
}

.action-btn i{
    font-size:16px;
}

.edit-btn{
    background:#DBEAFE;
    color:#2563EB;
}

.edit-btn:hover{
    background:#2563EB;
    color:#fff;
}

.delete-btn{
    background:#FEE2E2;
    color:#DC2626;
}

.delete-btn:hover{
    background:#DC2626;
    color:#fff;
}

.no-record{
    text-align:center;
    color:var(--text-light);
    padding:40px;
    font-size:16px;
}
/* ==========================================
   EDIT POPUP
========================================== */

.modal{

display:none;

position:fixed;

z-index:9999;

left:0;

top:0;

width:100%;

height:100%;

background:rgba(0,0,0,.55);

overflow:auto;

}

.modal-content{

background:var(--card);

width:80%;

max-width:900px;

margin:40px auto;

border-radius:12px;

overflow:hidden;

animation:popup .3s ease;

border:1px solid var(--border);

}

@keyframes popup{

from{

transform:scale(.8);

opacity:0;

}

to{

transform:scale(1);

opacity:1;

}

}

.modal-header{

background:#0d4d96;

color:#fff;

padding:18px 25px;

display:flex;

justify-content:space-between;

align-items:center;

}

.modal-header h2{

margin:0;

font-size:22px;

}

.closeModal{

font-size:28px;

cursor:pointer;

font-weight:bold;

}

.modal-body{

padding:25px;

max-height:75vh;

overflow-y:auto;

color:var(--text);

}
/* ==========================================
   Dashboard Cards
========================================== */

.user-cards{
display:grid;
grid-template-columns:repeat(4,1fr);
gap:20px;
margin-bottom:25px;
}

.user-card{
background:var(--card);
padding:20px;
border-radius:12px;
box-shadow:0 5px 15px rgba(0,0,0,.08);
display:flex;
align-items:center;
gap:15px;
border:1px solid var(--border);
}

.user-card i{
font-size:35px;
color:#0d4d96;
}

.user-card h2{
margin:0;
font-size:28px;
}

.user-card p{
margin:0;
color:var(--text-light);
}

/* ==========================================
   Search Card
========================================== */

.search-card{
background:var(--card);
padding:20px;
border-radius:12px;
box-shadow:0 5px 15px rgba(0,0,0,.08);
margin-bottom:25px;
border:1px solid var(--border);
}

/* ==========================================
   Table
========================================== */

.table-card{
background:var(--card);
padding:20px;
border-radius:12px;
box-shadow:0 5px 15px rgba(0,0,0,.08);
border:1px solid var(--border);
}

.erp-table{
width:100%;
border-collapse:collapse;
margin-top:20px;
}

.erp-table th{
background:var(--primary);
color:#fff;
padding:14px;
text-align:left;
}

.erp-table td{
padding:12px;
border-bottom:1px solid var(--border);
color:var(--text);
}

/* ==========================================
   Buttons
========================================== */

.edit-btn{
background:#0d6efd;
color:#fff;
border:none;
padding:8px 15px;
border-radius:6px;
cursor:pointer;
margin-right:6px;
}

.delete-btn{
background:#dc3545;
color:#fff;
padding:8px 15px;
border-radius:6px;
text-decoration:none;
}

/* ==========================================
   Popup
========================================== */

.modal{

display:none;

position:fixed;

left:0;
top:0;

width:100%;
height:100%;

background:rgba(0,0,0,.55);

justify-content:center;

align-items:center;

z-index:9999;

}

.modal-box{

background:var(--card);

width:90%;

max-width:900px;

max-height:90vh;

overflow-y:auto;

border-radius:12px;

animation:popup .25s ease;

border:1px solid var(--border);

}

@keyframes popup{

from{

transform:scale(.8);
opacity:0;

}

to{

transform:scale(1);
opacity:1;

}

}

.modal-header{

display:flex;

justify-content:space-between;

align-items:center;

padding:18px 25px;

border-bottom:1px solid var(--border);

color:var(--text);

}

.modal-header h2{

margin:0;

}

.closeModal{

font-size:30px;

background:none;

border:none;

cursor:pointer;

}

.modal-body{

padding:25px;

}

.loading{

text-align:center;

font-size:18px;

padding:50px;

color:var(--text);

}

/* ==========================================
   Responsive
========================================== */

@media(max-width:992px){

.user-cards{

grid-template-columns:repeat(2,1fr);

}

}

@media(max-width:600px){

.user-cards{

grid-template-columns:1fr;

}

}
/* =====================================================
   ANNOUNCEMENTS & UPCOMING DEADLINES
===================================================== */

.dashboard-bottom{

    display:grid;
    grid-template-columns:repeat(2,1fr);
    gap:30px;
    margin-top:35px;

}

/* Main Card */

.dashboard-box{

    background:#ffffff;

    border-top:4px solid var(--primary);

    border-radius:20px;

    padding:30px;

    box-shadow:0 10px 25px rgba(0,0,0,.08);

    transition:0.3s ease;

}

.dashboard-box:hover{

    transform:translateY(-5px);

    box-shadow:0 18px 35px rgba(0,0,0,.12);

}

/* Card Heading */

.box-header{

    display:flex;

    justify-content:space-between;

    align-items:center;

    padding-bottom:18px;

    margin-bottom:20px;

    border-bottom:1px solid #ececec;

}

.box-header h3{

    display:flex;

    align-items:center;

    gap:12px;

    margin:0;

    font-size:24px;

    font-weight:700;

    color:var(--primary);

}

.box-header a{

    text-decoration:none;

    color:var(--primary);

    font-size:14px;

    font-weight:600;

}

.box-header a:hover{

    text-decoration:underline;

}

/* ==========================
   Announcement Item
========================== */

.announcement-item{

    display:flex;

    align-items:center;

    gap:18px;

    padding:18px 0;

    border-bottom:1px solid #f1f1f1;

}

.announcement-item:last-child{

    border-bottom:none;

}

.announcement-icon{

    width:55px;

    height:55px;

    border-radius:50%;

    display:flex;

    justify-content:center;

    align-items:center;

    color:#fff;

    font-size:22px;

    flex-shrink:0;

}

.blue{

    background:#2563eb;

}

.green{

    background:#10b981;

}

.orange{

    background:#f59e0b;

}

.announcement-content{

    flex:1;

}

.announcement-content h4{

    margin:0;

    font-size:18px;

    font-weight:700;

    color:#1e293b;

}

.announcement-content p{

    margin-top:5px;

    font-size:14px;

    color:#64748b;

}
/* ==========================================
   FORCE NEW STAT CARD ICON STYLE
========================================== */

.stat-card .stat-icon{
    width:60px !important;
    height:60px !important;
    display:flex !important;
    align-items:center !important;
    justify-content:center !important;
    border-radius:16px !important;
    margin-bottom:18px !important;
}

.stat-card .stat-icon i{
    display:flex !important;
    align-items:center !important;
    justify-content:center !important;
    position:static !important;
    opacity:1 !important;
    font-size:28px !important;
    color:#ffffff !important;
}

.stat-card .stat-icon.blue{
    background:#2563EB !important;
}

.stat-card .stat-icon.green{
    background:#10B981 !important;
}

.stat-card .stat-icon.orange{
    background:#F59E0B !important;
}

.stat-card .stat-icon.red{
    background:#EF4444 !important;
}

.stat-card .stat-icon.purple{
    background:#7C3AED !important;
}


/* ==========================================================
   END OF FILE
========================================================== */
