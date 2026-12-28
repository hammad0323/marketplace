<?php include 'partials/header.php' ?>

<!-- Custom CSS for the Blog Section -->
<style>
    :root {
        --brand-color: #025957;
        --glass-bg: rgba(255, 255, 255, 0.45);
        --glass-border: rgba(255, 255, 255, 0.25);
        --card-radius: 20px;
        --transition-smooth: all 0.5s cubic-bezier(0.16, 1, 0.3, 1);
    }

    .blog-section {
        padding: 80px 0;
        background: radial-gradient(circle at top right, rgba(2, 89, 87, 0.08), transparent 40%),
                    radial-gradient(circle at bottom left, rgba(2, 89, 87, 0.04), transparent 50%);
    }

    .section-title-wrapper {
        margin-bottom: 50px;
    }

    .section-tag {
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 2px;
        color: var(--brand-color);
        font-weight: 700;
        display: block;
        margin-bottom: 8px;
    }

    .section-main-title {
        font-size: 2.25rem;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.5px;
    }

    /* Column Spacing Wrapper */
    .blog-card-item {
        margin-bottom: 30px;
        padding: 0 15px;
    }

    /* Premium Blog Card Styling */
    .blog-card-link {
        text-decoration: none !important;
        display: block;
    }

    .blog-card {
        position: relative;
        border-radius: var(--card-radius);
        overflow: hidden;
        background: #ffffff;
        box-shadow: 0 4px 30px rgba(0, 0, 0, 0.03);
        border: 1px solid rgba(0, 0, 0, 0.04);
        transition: var(--transition-smooth);
        height: 320px;
    }

    .blog-img-wrapper {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        overflow: hidden;
    }

    .blog-img-wrapper::after {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(to top, rgba(15, 23, 42, 0.95) 0%, rgba(15, 23, 42, 0.4) 50%, transparent 100%);
        transition: var(--transition-smooth);
        z-index: 1;
    }

    .blog-card-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: var(--transition-smooth);
        transform: scale(1.02);
    }

    /* Glassmorphic Content Wrapper */
    .blog-card-content {
        position: absolute;
        bottom: 20px;
        left: 20px;
        right: 20px;
        padding: 20px;
        background: var(--glass-bg);
        backdrop-filter: blur(16px) saturate(120%);
        -webkit-backdrop-filter: blur(16px) saturate(120%);
        border: 1px solid var(--glass-border);
        border-radius: 16px;
        z-index: 2;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        transition: var(--transition-smooth);
    }

    .blog-card-title {
        font-size: 1.1rem;
        font-weight: 700;
        color: black;
        margin: 0;
        line-height: 1.4;
        transition: var(--transition-smooth);
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    /* Interactive Hover States */
    .blog-card-link:hover .blog-card {
        transform: translateY(-10px);
        box-shadow: 0 20px 40px rgba(2, 89, 87, 0.15);
        border-color: rgba(2, 89, 87, 0.2);
    }

    .blog-card-link:hover .blog-card-img {
        transform: scale(1.1);
    }

    .blog-card-link:hover .blog-img-wrapper::after {
        background: linear-gradient(to top, rgba(2, 89, 87, 0.9) 0%, rgba(15, 23, 42, 0.5) 60%, transparent 100%);
    }

    .blog-card-link:hover .blog-card-content {
        background: rgba(255, 255, 255, 0.95);
        transform: translateY(-5px);
        border-color: rgba(2, 89, 87, 0.1);
    }

    .blog-card-link:hover .blog-card-title {
        color: var(--brand-color);
    }

    /* Green blog cards */
    .blog-card.blog-card-green {
        background: linear-gradient(135deg, #013d3d 0%, var(--brand-color) 60%, #0b7a75 100%);
        height: 240px;
    }

    .blog-card-green .blog-card-content {
        top: 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        background: rgba(255, 255, 255, 0.1);
    }

    .blog-card-green .blog-card-title {
        color: #ffffff;
        font-size: 1.15rem;
        -webkit-line-clamp: 5;
    }

    /* Sidebar Styles */
    .sidebar-widget {
        background: #ffffff;
        border-radius: var(--card-radius);
        padding: 25px;
        box-shadow: 0 4px 30px rgba(0, 0, 0, 0.03);
        border: 1px solid rgba(0, 0, 0, 0.04);
        margin-bottom: 30px;
    }

    .sidebar-widget-title {
        font-size: 1.2rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 20px;
        padding-bottom: 12px;
        border-bottom: 2px solid var(--brand-color);
    }

    .sidebar-blog-item {
        display: flex;
        gap: 15px;
        margin-bottom: 15px;
        padding-bottom: 15px;
        border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        transition: var(--transition-smooth);
    }

    .sidebar-blog-item:last-child {
        border-bottom: none;
        margin-bottom: 0;
        padding-bottom: 0;
    }

    .sidebar-blog-item:hover {
        transform: translateX(5px);
    }

    .sidebar-blog-img {
        width: 80px;
        height: 80px;
        flex-shrink: 0;
        border-radius: 12px;
        overflow: hidden;
    }

    .sidebar-blog-img img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .sidebar-blog-content {
        flex: 1;
    }

    .sidebar-blog-content h4 {
        font-size: 0.95rem;
        font-weight: 600;
        color: #0f172a;
        margin: 0 0 5px 0;
        line-height: 1.3;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .sidebar-blog-content h4 a {
        color: #0f172a;
        text-decoration: none;
        transition: var(--transition-smooth);
    }

    .sidebar-blog-content h4 a:hover {
        color: var(--brand-color);
    }

    .sidebar-blog-content small {
        color: #64748b;
        font-size: 0.8rem;
    }

    /* Pagination Styles */
    .pagination-wrapper {
        margin-top: 40px;
    }

    .pagination {
        gap: 5px;
        flex-wrap: wrap;
    }

    .pagination .page-item .page-link {
        border: 1px solid rgba(0, 0, 0, 0.08);
        border-radius: 8px !important;
        padding: 10px 18px;
        color: #0f172a;
        font-weight: 500;
        transition: var(--transition-smooth);
        background: #ffffff;
        min-width: 45px;
        text-align: center;
    }

    .pagination .page-item .page-link:hover {
        background: var(--brand-color);
        color: #ffffff;
        border-color: var(--brand-color);
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(2, 89, 87, 0.15);
    }

    .pagination .page-item.active .page-link {
        background: var(--brand-color);
        color: #ffffff;
        border-color: var(--brand-color);
        box-shadow: 0 8px 20px rgba(2, 89, 87, 0.2);
    }

    .pagination .page-item.disabled .page-link {
        opacity: 0.5;
        cursor: not-allowed;
        transform: none !important;
    }

    .pagination .page-item .page-link i {
        font-size: 0.9rem;
    }

    @media (max-width: 991px) {
        .blog-section {
            padding: 50px 0;
        }
        .section-main-title {
            font-size: 1.75rem;
        }
        .blog-card {
            height: 320px;
        }
        .blog-card-title {
            font-size: 1rem;
        }
    }

    @media (max-width: 767px) {
        .blog-card {
            height: 280px;
        }
        .blog-card-content {
            padding: 15px;
        }
        .blog-card-title {
            font-size: 0.95rem;
        }
        .sidebar-blog-img {
            width: 60px;
            height: 60px;
        }
        .sidebar-blog-content h4 {
            font-size: 0.85rem;
        }
    }
</style>

<section class="blog-section">
    <div class="container">
        
        <!-- Header Section -->
        <div class="row">
            <div class="col-lg-12 text-center section-title-wrapper">
                <span class="section-tag">Insights</span>
                <h2 class="section-main-title">Latest Blogs & Updates</h2>
            </div>
        </div>

        <!-- Main Content Row -->
        <div class="row">
            
            <!-- Blog Posts Column -->
            <div class="col-lg-9">
                
                <!-- 3-Card Grid Row -->
                <div class="row">
                    
                    <?php
                    // Pagination variables
                    $limit = 12; // Number of blogs per page
                    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
                    $offset = ($page - 1) * $limit;
                    
                    // Get total number of blogs
                    $count_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM blogs");
                    $count_row = mysqli_fetch_assoc($count_query);
                    $total_blogs = $count_row['total'];
                    $total_pages = ceil($total_blogs / $limit);
                    
                    // Fetch blogs with limit and offset
                    $select_blog = mysqli_query($conn, "SELECT * FROM blogs ORDER BY id DESC LIMIT $limit OFFSET $offset");
                    
                    // New blog posts shown first, on page 1 only
                    // 'url' is the file name inside the /blog/ folder, without .php
                    $new_blogs = [
                        ['url' => 'ramadan-2027-dates-calendar-fasting-times', 'heading' => 'Ramadan 2027 - Expected Dates, Calendar, Fasting Times and Eid al-Fitr'],
                        ['url' => 'ramadan-prayer-times-2027', 'heading' => 'Ramadan Prayer Times 2027 - Calendar, Suhoor, Iftar, and Daily Salah'],
                        ['url' => 'zakat-during-ramadan-2027', 'heading' => 'Zakat During Ramadan 2027- Rules, Benefits, Calculation, and Zakat al-Fitr'],
                        ['url' => 'eid-al-fitr-2027-usa-canada', 'heading' => 'Eid al-Fitr 2027 in USA - Dates, Moon Sighting, and Celebrations'],
                        ['url' => 'taraweeh-dua-in-arabic-and-english', 'heading' => 'Taraweeh Dua in Arabic, English, and Transliteration'],
                        ['url' => 'dua-for-entering-masjid', 'heading' => 'Dua for Entering Masjid- Arabic, English Meaning and Sunnah'],
                        ['url' => 'dua-of-musa-for-speech', 'heading' => 'Dua of Musa (AS) for Speech, Confidence, and Ease'],
                        ['url' => 'laylatul-qadr-dua', 'heading' => 'Laylatul Qadr Dua- Arabic, English Meaning and How to Pray'],
                    ];
                    
                    if($page == 1) {
                        foreach($new_blogs as $new_blog) {
                    ?>
                        <div class="col-lg-4 col-md-6">
                            <div class="blog-card-item">
                                <a href="https://www.thehashir.com/blog/<?php echo $new_blog['url']; ?>" class="blog-card-link">
                                    <div class="blog-card blog-card-green">
                                        <div class="blog-card-content">
                                            <h3 class="blog-card-title"><?php echo htmlspecialchars($new_blog['heading']); ?></h3>
                                        </div>
                                    </div>
                                </a>
                            </div>
                        </div>
                    <?php
                        }
                    }
                    
                    if(mysqli_num_rows($select_blog) > 0) {
                        while($fetch_blog = mysqli_fetch_array($select_blog)) {
                    ?>
                        <div class="col-lg-4 col-md-6">
                            <div class="blog-card-item">
                                <a href="https://www.thehashir.com/blog/<?php echo $fetch_blog['url'] ?>/<?php echo $fetch_blog['id'] ?>" class="blog-card-link">
                                    <div class="blog-card blog-card-green">
                                        <div class="blog-card-content">
                                            <h3 class="blog-card-title"><?php echo htmlspecialchars($fetch_blog['heading']); ?></h3>
                                        </div>
                                    </div>
                                </a>
                            </div>
                        </div>
                    <?php 
                        }
                    } else {
                        echo '<div class="col-12"><p class="text-center">No blogs found.</p></div>';
                    }
                    ?>
                    
                    <!-- Static Cards (You can remove these if dynamic cards are enough) -->
                    <!-- Card 1 -->
                    <!--<div class="col-lg-4 col-md-6">-->
                    <!--    <div class="blog-card-item">-->
                    <!--        <a href="https://www.thehashir.com/blog/eid-ul-adha-guide-canada-2026" class="blog-card-link">-->
                    <!--            <div class="blog-card">-->
                    <!--                <div class="blog-img-wrapper">-->
                    <!--                    <img src="https://www.thehashir.com/images/blogs/Eid ul Adha 2026 in Canada.png" alt="Minimalist Architecture" class="blog-card-img">-->
                    <!--                </div>-->
                    <!--                <div class="blog-card-content">-->
                    <!--                    <h3 class="blog-card-title">Eid ul Adha 2026, Your Complete Guide to Celebrations</h3>-->
                    <!--                </div>-->
                    <!--            </div>-->
                    <!--        </a>-->
                    <!--    </div>-->
                    <!--</div>-->

                    <!-- Card 2 -->
                    <!--<div class="col-lg-4 col-md-6">-->
                    <!--    <div class="blog-card-item">-->
                    <!--        <a href="https://www.thehashir.com/blog/eid-ul-adha-events" class="blog-card-link">-->
                    <!--            <div class="blog-card">-->
                    <!--                <div class="blog-img-wrapper">-->
                    <!--                    <img src="https://www.thehashir.com/images/blogs/Best Eid ul Adha Bazaars & Events .png" alt="SaaS Workspace Aesthetic" class="blog-card-img">-->
                    <!--                </div>-->
                    <!--                <div class="blog-card-content">-->
                    <!--                    <h3 class="blog-card-title">Best Eid ul Adha Bazaars & Events Across Canada in 2026</h3>-->
                    <!--                </div>-->
                    <!--            </div>-->
                    <!--        </a>-->
                    <!--    </div>-->
                    <!--</div>-->

                    <!-- Card 3 -->
                    <!--<div class="col-lg-4 col-md-6">-->
                    <!--    <div class="blog-card-item">-->
                    <!--        <a href="https://www.thehashir.com/blog/eid-ul-adha-prayer-times-canada" class="blog-card-link">-->
                    <!--            <div class="blog-card">-->
                    <!--                <div class="blog-img-wrapper">-->
                    <!--                    <img src="https://www.thehashir.com/images/blogs/prayer times.png" alt="Premium Interior Space" class="blog-card-img">-->
                    <!--                </div>-->
                    <!--                <div class="blog-card-content">-->
                    <!--                    <h3 class="blog-card-title">Eid ul Adha 2026 Mosque Prayer Times Directory</h3>-->
                    <!--                </div>-->
                    <!--            </div>-->
                    <!--        </a>-->
                    <!--    </div>-->
                    <!--</div>-->

                    <!-- Pagination -->
                    <?php if($total_pages > 1) { ?>
                        <div class="col-12">
                            <div class="pagination-wrapper">
                                <nav aria-label="Blog pagination">
                                    <ul class="pagination justify-content-center">
                                        <!-- Previous Button -->
                                        <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $page - 1; ?>" aria-label="Previous">
                                                <i class="bi bi-arrow-left"></i>
                                            </a>
                                        </li>
                                        
                                        <!-- Page Numbers -->
                                        <?php 
                                        $start_page = max(1, $page - 2);
                                        $end_page = min($total_pages, $page + 2);
                                        
                                        if($start_page > 1) {
                                            echo '<li class="page-item"><a class="page-link" href="?page=1">1</a></li>';
                                            if($start_page > 2) {
                                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                            }
                                        }
                                        
                                        for($i = $start_page; $i <= $end_page; $i++) {
                                            $active = ($i == $page) ? 'active' : '';
                                            echo '<li class="page-item ' . $active . '"><a class="page-link" href="?page=' . $i . '">' . $i . '</a></li>';
                                        }
                                        
                                        if($end_page < $total_pages) {
                                            if($end_page < $total_pages - 1) {
                                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                            }
                                            echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '">' . $total_pages . '</a></li>';
                                        }
                                        ?>
                                        
                                        <!-- Next Button -->
                                        <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $page + 1; ?>" aria-label="Next">
                                                <i class="bi bi-arrow-right"></i>
                                            </a>
                                        </li>
                                    </ul>
                                </nav>
                            </div>
                        </div>
                    <?php } ?>
                    
                </div>
            </div>
            
            <!-- Sidebar Column -->
            <div class="col-lg-3">
                
                <!-- Latest Blogs Widget -->
                <div class="sidebar-widget">
                    <h3 class="sidebar-widget-title">Latest Blogs</h3>
                    <?php
                    $latest_query = mysqli_query($conn, "SELECT * FROM blogs ORDER BY id DESC LIMIT 5");
                    while($latest_blog = mysqli_fetch_array($latest_query)) {
                    ?>
                        <div class="sidebar-blog-item">
                            <div class="sidebar-blog-img">
                                <img src="https://www.thehashir.com/images/blogs/<?php echo $latest_blog['image'] ?: 'prayer times.png'; ?>" alt="<?php echo htmlspecialchars($latest_blog['heading']); ?>">
                            </div>
                            <div class="sidebar-blog-content">
                                <h4><a href="https://www.thehashir.com/blog/<?php echo $latest_blog['url'] ?>/<?php echo $latest_blog['id'] ?>"><?php echo htmlspecialchars($latest_blog['heading']); ?></a></h4>
                                <small><i class="far fa-calendar-alt"></i> <?php echo date('M d, Y', strtotime($latest_blog['created_at'] ?? 'now')); ?></small>
                            </div>
                        </div>
                    <?php } ?>
                </div>
                
                <!-- Featured Blogs Widget (Optional) -->
                <div class="sidebar-widget">
                    <h3 class="sidebar-widget-title">Featured Posts</h3>
                    <?php
                    $featured_query = mysqli_query($conn, "SELECT * FROM blogs ORDER BY id DESC LIMIT 3 OFFSET 0");
                    while($featured_blog = mysqli_fetch_array($featured_query)) {
                    ?>
                        <div class="sidebar-blog-item">
                            <div class="sidebar-blog-img">
                                <img src="https://www.thehashir.com/images/blogs/<?php echo $featured_blog['image'] ?: 'prayer times.png'; ?>" alt="<?php echo htmlspecialchars($featured_blog['heading']); ?>">
                            </div>
                            <div class="sidebar-blog-content">
                                <h4><a href="https://www.thehashir.com/blog/<?php echo $featured_blog['url'] ?>/<?php echo $featured_blog['id'] ?>"><?php echo htmlspecialchars($featured_blog['heading']); ?></a></h4>
                                <small><i class="far fa-calendar-alt"></i> <?php echo date('M d, Y', strtotime($featured_blog['created_at'] ?? 'now')); ?></small>
                            </div>
                        </div>
                    <?php } ?>
                </div>
                
            </div>
            
        </div>
    </div>
</section>

<?php include 'partials/footer.php' ?>
