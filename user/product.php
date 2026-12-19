<?php 
include('header.php');

// FETCH COUNTS & PRODUCTS BASED ON AVAILABILITY FILTER
$availability_filter = isset($_GET['avail']) ? trim($_GET['avail']) : 'all';

$total_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `product`");
$total_count = mysqli_fetch_assoc($total_q)['count'];

$avail_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `product` WHERE `availability`='1'");
$avail_count = mysqli_fetch_assoc($avail_q)['count'];

$unavail_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `product` WHERE `availability`='0'");
$unavail_count = mysqli_fetch_assoc($unavail_q)['count'];

if ($availability_filter === '1') {
    $products_query = mysqli_query($con, "SELECT * FROM `product` WHERE `availability`='1' ORDER BY `sno` DESC");
    $page_subtitle = "Browse available products in the store.";
} elseif ($availability_filter === '0') {
    $products_query = mysqli_query($con, "SELECT * FROM `product` WHERE `availability`='0' ORDER BY `sno` DESC");
    $page_subtitle = "Browse currently unavailable products.";
} else {
    $products_query = mysqli_query($con, "SELECT * FROM `product` ORDER BY `sno` DESC");
    $page_subtitle = "Browse all products, view prices, availability, and detailed specifications.";
}

$products_list = [];
while ($row = mysqli_fetch_assoc($products_query)) {
    $products_list[] = $row;
}
?>

<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">

            <!-- PAGE HEADER -->
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between bg-transparent">
                        <h4 class="mb-sm-0 text-uppercase fw-bold text-dark" style="letter-spacing: 0.5px;">Products Catalog</h4>
                        <div class="page-title-right">
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="index.php">User</a></li>
                                <li class="breadcrumb-item active">Products</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STATS CARDS -->
            <div class="row mb-4 g-3">
                <div class="col-md-4">
                    <div class="card shadow-sm border-0" style="border-radius: 14px; background: #ffffff !important;">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between">
                            <div>
                                <p class="text-uppercase fw-semibold fs-12 mb-1" style="color: #64748b !important; letter-spacing: 0.5px;">Total Products</p>
                                <h3 class="fw-bold mb-0" style="color: #1e293b !important; font-size: 24px;"><?php echo $total_count; ?></h3>
                            </div>
                            <div class="avatar-sm flex-shrink-0">
                                <span class="avatar-title rounded-circle fs-20" style="background: rgba(79, 70, 229, 0.12) !important; color: #4f46e5 !important; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;">
                                    <i class="ri-shopping-bag-3-line"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card shadow-sm border-0" style="border-radius: 14px; background: #ffffff !important;">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between">
                            <div>
                                <p class="text-uppercase fw-semibold fs-12 mb-1" style="color: #64748b !important; letter-spacing: 0.5px;">Available Items</p>
                                <h3 class="fw-bold mb-0" style="color: #10b981 !important; font-size: 24px;"><?php echo $avail_count; ?></h3>
                            </div>
                            <div class="avatar-sm flex-shrink-0">
                                <span class="avatar-title rounded-circle fs-20" style="background: rgba(16, 185, 129, 0.12) !important; color: #10b981 !important; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;">
                                    <i class="ri-checkbox-circle-line"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card shadow-sm border-0" style="border-radius: 14px; background: #ffffff !important;">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between">
                            <div>
                                <p class="text-uppercase fw-semibold fs-12 mb-1" style="color: #64748b !important; letter-spacing: 0.5px;">Unavailable Items</p>
                                <h3 class="fw-bold mb-0" style="color: #ef4444 !important; font-size: 24px;"><?php echo $unavail_count; ?></h3>
                            </div>
                            <div class="avatar-sm flex-shrink-0">
                                <span class="avatar-title rounded-circle fs-20" style="background: rgba(239, 68, 68, 0.12) !important; color: #ef4444 !important; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;">
                                    <i class="ri-close-circle-line"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- AVAILABILITY FILTER NAV TABS -->
            <ul class="nav nav-pills nav-custom nav-custom-light mb-3" role="tablist">
                <li class="nav-item">
                    <a class="nav-link <?php echo ($availability_filter == 'all' || empty($availability_filter)) ? 'active' : ''; ?> px-3 py-2 fw-medium" href="product.php?avail=all">
                        <i class="ri-shopping-bag-3-line me-1 align-middle"></i> All Products 
                        <span class="badge bg-secondary ms-1"><?php echo $total_count; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $availability_filter === '1' ? 'active' : ''; ?> px-3 py-2 fw-medium" href="product.php?avail=1">
                        <i class="ri-checkbox-circle-line me-1 align-middle"></i> Available Only 
                        <span class="badge bg-success ms-1"><?php echo $avail_count; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $availability_filter === '0' ? 'active' : ''; ?> px-3 py-2 fw-medium" href="product.php?avail=0">
                        <i class="ri-close-circle-line me-1 align-middle"></i> Unavailable Only 
                        <span class="badge bg-danger ms-1"><?php echo $unavail_count; ?></span>
                    </a>
                </li>
            </ul>

            <!-- MAIN PRODUCTS TABLE CONTAINER -->
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm border-0 mb-4" style="border-radius: 16px; overflow: hidden; background: var(--vz-card-bg);">
                        <div class="card-header border-bottom-0 pt-4 px-4 bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-3">
                            <div>
                                <h5 class="card-title mb-1 fw-bold text-dark">Store Products</h5>
                                <p class="text-muted mb-0 fs-13"><?php echo $page_subtitle; ?></p>
                            </div>
                        </div>

                        <div class="card-body p-4">
                            <div class="table-responsive" style="overflow-x: auto; width: 100%; -webkit-overflow-scrolling: touch;">
                                <table id="userProductsTable" class="table table-bordered align-middle table-nowrap mb-0" style="width: 100%;">
                                    <thead class="table-light text-muted fs-12 text-uppercase">
                                        <tr>
                                            <th style="width: 50px;">S.No</th>
                                            <th style="width: 80px;">Image</th>
                                            <th>Product Name</th>
                                            <th>Price</th>
                                            <th>Availability</th>
                                            <th>Description</th>
                                            <th style="width: 100px;" class="text-center">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $i = 1;
                                        foreach ($products_list as $row): 
                                            $img_path = !empty($row['image']) && file_exists('../img/' . $row['image']) ? '../img/' . htmlspecialchars($row['image']) : '../img/placeholder.png';
                                            $is_available = $row['availability'] == 1;
                                        ?>
                                            <tr>
                                                <td class="fw-semibold text-muted"><?php echo $i++; ?></td>
                                                <td>
                                                    <a href="<?php echo $img_path; ?>" target="_blank" class="d-inline-block">
                                                        <img src="<?php echo $img_path; ?>" class="rounded shadow-sm" style="width: 50px; height: 50px; object-fit: cover; border: 1px solid rgba(0,0,0,0.08);" alt="<?php echo htmlspecialchars($row['name']); ?>">
                                                    </a>
                                                </td>
                                                <td>
                                                    <h6 class="mb-0 fw-bold text-dark fs-14"><?php echo htmlspecialchars($row['name']); ?></h6>
                                                </td>
                                                <td>
                                                    <span class="text-success fw-bold fs-15">₹<?php echo number_format($row['price'], 2); ?></span>
                                                </td>
                                                <td>
                                                    <?php if ($is_available): ?>
                                                        <span class="badge bg-success-subtle text-success px-3 py-2 fs-11" style="border-radius: 30px;">
                                                            <i class="ri-checkbox-circle-fill align-middle me-1"></i> Available
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger-subtle text-danger px-3 py-2 fs-11" style="border-radius: 30px;">
                                                            <i class="ri-close-circle-fill align-middle me-1"></i> Unavailable
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="text-truncate text-muted fs-13" style="max-width: 260px;" title="<?php echo htmlspecialchars($row['detail']); ?>">
                                                        <?php echo htmlspecialchars($row['detail'] ?: '-'); ?>
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <div class="d-flex justify-content-center gap-1 flex-wrap">
                                                         <button class="btn btn-sm btn-soft-primary px-2 py-1 fw-medium" style="border-radius: 6px;" 
                                                                onclick="viewProductDetails(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>)">
                                                            <i class="ri-eye-line me-1 align-middle"></i> View
                                                        </button>
                                                        <?php if ((int)$row['availability'] === 1): ?>
                                                        <a href="cart.php?add=<?php echo (int)$row['sno']; ?>" class="btn btn-sm btn-success px-2 py-1 fw-medium" style="border-radius: 6px;">
                                                            <i class="ri-shopping-cart-2-line me-1 align-middle"></i> Buy Now
                                                        </a>
                                                        <?php endif; ?>
                                                        <a href="ticket_add.php?product_id=<?php echo (int)$row['sno']; ?>" class="btn btn-sm btn-primary px-2 py-1 fw-medium" style="border-radius: 6px;">
                                                            <i class="ri-question-answer-line me-1 align-middle"></i> Request Quote
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- PRODUCT DETAILS MODAL -->
<div class="modal fade" id="productDetailModal" tabindex="-1" aria-labelledby="productDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header px-4 pt-4 border-0">
                <h5 class="modal-title fw-bold text-dark fs-18" id="productDetailModalLabel">Product Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 pt-2">
                <div class="row g-4 align-items-center">
                    <!-- PRODUCT IMAGE PREVIEW -->
                    <div class="col-md-5 text-center">
                        <div class="p-3 bg-light rounded-3 d-flex align-items-center justify-content-center" style="min-height: 220px; border: 1px solid rgba(0,0,0,0.05);">
                            <img id="detail_img" src="" class="img-fluid rounded shadow-sm" style="max-height: 220px; object-fit: contain;">
                        </div>
                    </div>
                    <!-- PRODUCT INFO -->
                    <div class="col-md-7">
                        <h4 id="detail_name" class="fw-bold text-dark mb-2"></h4>
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="fs-22 fw-bold text-success" id="detail_price"></span>
                            <span id="detail_status_badge"></span>
                        </div>
                        
                        <div class="mb-3">
                            <h6 class="text-uppercase text-muted fs-11 fw-bold tracking-wider mb-2">Specifications & Details</h6>
                            <div id="detail_text" class="p-3 bg-light rounded-3 fs-13 text-secondary" style="white-space: pre-line; min-height: 100px; max-height: 180px; overflow-y: auto;">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer p-3 px-4 border-0 bg-light">
                <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal" style="border-radius: 8px;">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function viewProductDetails(productData) {
    document.getElementById("detail_name").innerText = productData.name;
    document.getElementById("detail_price").innerText = "₹" + parseFloat(productData.price).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById("detail_text").innerText = productData.detail ? productData.detail : "No additional specifications provided.";

    // Status Badge
    var statusBadge = document.getElementById("detail_status_badge");
    if (productData.availability == 1) {
        statusBadge.innerHTML = '<span class="badge bg-success-subtle text-success px-3 py-2 fs-11" style="border-radius: 30px;"><i class="ri-checkbox-circle-fill align-middle me-1"></i> Available</span>';
    } else {
        statusBadge.innerHTML = '<span class="badge bg-danger-subtle text-danger px-3 py-2 fs-11" style="border-radius: 30px;"><i class="ri-close-circle-fill align-middle me-1"></i> Unavailable</span>';
    }

    // Image
    var imgElem = document.getElementById("detail_img");
    if (productData.image && productData.image !== "") {
        imgElem.src = "../img/" + productData.image;
    } else {
        imgElem.src = "../img/placeholder.png";
    }

    // Show modal using BS5 API
    var myModal = new bootstrap.Modal(document.getElementById('productDetailModal'));
    myModal.show();
}
</script>

<?php include('footer.php'); ?>

<script>
$(document).ready(function() {
    if ($.fn.DataTable) {
        $('#userProductsTable').DataTable({
            responsive: false,
            scrollX: true,
            order: [[0, 'asc']],
            language: {
                searchPlaceholder: "Search products...",
                search: ""
            }
        });
    }
});
</script>
