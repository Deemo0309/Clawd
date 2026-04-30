<?php
include '../dbconnect.php';
session_start();

$id = $_GET['id'] ?? null;
if (!$id) die("Product ID missing.");

// Fetch product
$stmt = $conn->prepare("SELECT * FROM product WHERE id = ?");
$stmt->execute([$id]);
$product = $stmt->fetch();
if (!$product) die("Product not found.");

// Fetch extra images
$stmtExtra = $conn->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
$stmtExtra->execute([$product['id']]);
$extraImages = $stmtExtra->fetchAll(PDO::FETCH_COLUMN);

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Edit Product</title>
<style>

    #returnBtn {
    display: none;             /* initially hidden */
    margin-left: 10px;
    padding: 4px 10px;
    font-size: 13px;
    cursor: pointer;
    border: none;
    border-radius: 5px;
    background-color: #27ae60; /* green color */
    color: #fff;
    transition: background 0.3s ease, transform 0.2s ease;
}

#returnBtn:hover {
    background-color: #1e8449; /* darker green on hover */
    transform: translateY(-1px);
}

/* ===== BODY & CONTAINER ===== */
body { 
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
    background: #f4f6f9; 
    margin: 0; 
    padding: 40px; 
}

.edit-container { 
    display: flex; 
    flex-wrap: wrap; 
    gap: 40px; 
    max-width: 1000px; 
    margin: auto; 
    background: #fff; 
    padding: 30px; 
    border-radius: 10px; 
    box-shadow: 0 6px 20px rgba(0,0,0,0.1); 
}

/* ===== FORM SECTION ===== */
.form-section { 
    flex: 1; 
    min-width: 300px; 
}

.form-section h2 { 
    color: #2c3e50; 
    margin-bottom: 20px; 
}

label { 
    display: block; 
    margin-bottom: 6px; 
    font-weight: 600; 
    color: #34495e; 
}

input, select, button { 
    width: 100%; 
    padding: 12px; 
    margin-bottom: 15px; 
    border: 1px solid #ccc; 
    border-radius: 8px; 
    font-size: 14px; 
    background: #fff; 
    transition: border 0.3s ease, box-shadow 0.3s ease; 
}

input:focus, select:focus { 
    outline: none; 
    border-color: #463402; 
    box-shadow: 0 0 5px rgba(70,52,2,0.4); 
}

button { 
    background: #463402; 
    color: #fff; 
    font-weight: 600; 
    cursor: pointer; 
    transition: background 0.3s ease, transform 0.2s ease; 
}

button:hover { 
    background: #2c2401; 
    transform: translateY(-2px); 
}

/* ===== PREVIEW SECTION ===== */
.preview-section { 
    flex: 1; 
    min-width: 300px; 
    text-align: center; 
}

.preview-section h2, .preview-section h3 { 
    color: #2c3e50; 
    margin-bottom: 15px; 
}

.preview-images { 
    display: flex; 
    gap: 15px; 
    flex-wrap: wrap; 
    justify-content: center; 
}

.preview-box {
    position: relative;  /* needed for absolute child */
    flex: 1;
    max-width: 160px;
    display: flex;
    flex-direction: column;
    align-items: center;
    border: 1px solid #ddd;
    padding: 10px;
    border-radius: 10px;
    background: #fafafa;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.preview-box:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
}

/* Delete button overlay in top-right */
.delete-extra-btn {
    position: absolute;
    top: 2px;
    background: #c0392b;
    color: #fff;
    font-size: 12px;
    padding: 2px 6px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    z-index: 10;
}

.preview-box img { 
    width: 100%; 
    height: auto; 
    border-radius: 8px; 
    border: 1px solid #ccc; 
    transition: transform 0.3s ease; 
}

.preview-box img:hover { 
    transform: scale(1.05); 
}

.preview-box p { 
    margin: 8px 0 0 0; 
    font-weight: 500; 
    color: #555; 
}

/* ===== TOAST ===== */
#toast { 
    position: fixed; 
    bottom: 20px; 
    left: 50%; 
    transform: translateX(-50%); 
    background: #000; 
    color: #fff; 
    padding: 12px 22px; 
    border-radius: 8px; 
    display: none; 
    z-index: 9999; 
    font-weight: 500; 
    box-shadow: 0 4px 12px rgba(0,0,0,0.2); 
}

/* ===== RESPONSIVE ===== */
@media(max-width: 850px) {
    .edit-container { flex-direction: column; padding: 20px; }
    .preview-images { justify-content: flex-start; }
}
@media(max-width: 500px){
    .preview-box { max-width: 100%; }
}

/* ===== EXTRA IMAGES + LIVE DEMO GROUP ===== */
.extra-live-group {
    display: flex;
    flex-direction: column;
    gap: 20px; /* space between extra images and live demo */
    padding: 15px;
    border-radius: 12px;
    background: #f4f6f9;
    border: 2px solid #2c3e50;
    margin-bottom: 30px;
}

/* Extra Images inside group */
.extra-live-group .preview-images {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    justify-content: center;
}

/* Live demo box */
#demoPreviewContainer .preview-box {
    max-width: 180px; /* slightly bigger */
    margin: auto;
    border: 2px solid #463402;
    padding: 10px;
    background: #fffbe6;
}

</style>
</head>
<body>

<div class="edit-container">

<!-- ===== FORM ===== -->
<div class="form-section">
<h2>Edit Product</h2>
<form action="update_product.php" method="POST" enctype="multipart/form-data">
 <input type="hidden" name="id" value="<?php echo htmlspecialchars($product['id']); ?>">

<label>Product Name:</label>
<input type="text" name="product_name" value="<?php echo htmlspecialchars($product['product_name']); ?>">

<label>Category:</label>
<select name="category" id="categorySelect">
<option value="">-- Select Category --</option>
<?php 
$categories = ["Sofa","Bed","Dining","Tables","Home Decor","Chairs","Storages"];
foreach($categories as $cat){
    $sel = ($product['category']==$cat) ? "selected" : "";
    echo "<option value='$cat' $sel>$cat</option>";
}
?>
</select>

<label>Subcategory:</label>
<select name="sub_category" id="subcategorySelect"><option value="">-- Select Subcategory --</option></select>

<label>Price:</label>
<input type="number" step="0.01" name="price" value="<?php echo htmlspecialchars($product['price']); ?>">

<label>Stock Quantity:</label>
<input type="number" name="stock" min="0" value="<?php echo htmlspecialchars($product['stock']); ?>" required>

<label>Main Image:</label>
<input type="file" name="image" id="imageInput">

<label>Hover Image:</label>
<input type="file" name="hover_image" id="hoverInput">

<label>Extra Images (Gallery Swipe):</label>
<input type="file" name="extra_images[]" id="extraInput" multiple>

<input type="hidden" name="deleted_extra_images" id="deletedExtraImages" value="">

<button type="submit">Update Product</button>
</form>
</div>

<!-- ===== PREVIEW ===== -->
<div class="preview-section">
<h2>Image Preview</h2>
<div class="preview-images">
    <div class="preview-box"><p>Main Image</p><img id="previewMain" src="../<?php echo htmlspecialchars($product['image_path']); ?>"></div>
    <div class="preview-box"><p>Hover Image</p><img id="previewHover" src="../<?php echo htmlspecialchars($product['hover_image'] ?? $product['image_path']); ?>"></div>
</div>

<h3>Extra Images & Live Demo</h3>
<div class="extra-live-group">

    <!-- Extra Images -->
    <div class="preview-images" id="extraPreview">
    <?php
    if($extraImages){
        foreach($extraImages as $img){
            echo '<div class="preview-box" data-img="'.htmlspecialchars($img).'">';
            echo '<p>Extra Image</p>';
            echo '<img src="../'.htmlspecialchars($img).'">';
            echo '<button type="button" class="delete-extra-btn">×</button>'; // small X overlay
            echo '</div>';
        }
    }
    ?>


<div class="preview-images" id="demoPreviewContainer"></div>
</div>
</div>
</div>

<div id="toast">
    <span id="toastMessage"></span>
    <button id="returnBtn" style="display:none;">Return</button>
</div>

<script>
// ===== Subcategories =====
const subcategories = {
    "Sofa":["1-seater","2-seater","3-seater","4-seater","Ottoman","Recliner","Sectional Sofa","Sectionals"],
    "Bed":["Bed Frames","Mattresses","pillows and bolsters"],
    "Tables":["Coffee Table","Desks","Dining Table","Office Table"],
    "Dining":["Dining Chairs","Dining Sets"],
    "Home Decor":["Divider","Mirrors"],
    "Chairs":["Stools","Bean Bags"],
    "Storages":["Booktrack","File Cabinets"]
};

const categorySelect = document.getElementById('categorySelect');
const subcategorySelect = document.getElementById('subcategorySelect');

function populateSubcategories(selectedCategory,currentValue){
    subcategorySelect.innerHTML='<option value="">-- Select Subcategory --</option>';
    if(subcategories[selectedCategory]){
        subcategories[selectedCategory].forEach(sub=>{
            const opt=document.createElement('option');
            opt.value=sub; opt.textContent=sub;
            if(sub===currentValue) opt.selected=true;
            subcategorySelect.appendChild(opt);
        });
    }
}

populateSubcategories(categorySelect.value,"<?php echo htmlspecialchars($product['sub_category']); ?>");
categorySelect.addEventListener('change',()=>populateSubcategories(categorySelect.value,""));

// ===== Preview Images =====
const previewMain = document.getElementById('previewMain');
const previewHover = document.getElementById('previewHover');
const extraPreview = document.getElementById('extraPreview');

// ===== Update Previews =====
document.getElementById('imageInput').addEventListener('change', e => {
    const file = e.target.files[0];
    if(file) {
        previewMain.src = URL.createObjectURL(file);
        updateDemoImages();
    }
});

document.getElementById('hoverInput').addEventListener('change', e => {
    const file = e.target.files[0];
    if(file) {
        previewHover.src = URL.createObjectURL(file);
        updateDemoImages();
    }
});

document.getElementById('extraInput').addEventListener('change', e => {
    const files = Array.from(e.target.files);
    files.forEach((file,index) => {
        const box=document.createElement('div');
        box.className='preview-box';
        const p=document.createElement('p');
        p.textContent='Extra Image';
        const img=document.createElement('img');
        img.src=URL.createObjectURL(file);
        box.appendChild(p);
        box.appendChild(img);
        extraPreview.appendChild(box);
    });
    updateDemoImages();
});

// ===== Demo Live Swipe =====
let demoImages = [];
let currentIndex = 0;
const demoContainer = document.getElementById('demoPreviewContainer');

function updateDemoImages(){
    demoImages = [];
    demoImages.push(previewMain.src);
    demoImages.push(previewHover.src);
    extraPreview.querySelectorAll('img').forEach(img => demoImages.push(img.src));
    renderDemoImage();
}

function renderDemoImage(){
    if(demoImages.length===0) return;
    demoContainer.innerHTML='';
    const box=document.createElement('div');
    box.className='preview-box';
    const img=document.createElement('img');
    img.src = demoImages[currentIndex];
    const p=document.createElement('p');
    p.textContent='Live Demo';
    box.appendChild(p);
    box.appendChild(img);
    demoContainer.appendChild(box);
}

// ===== Auto-Swipe =====
function startAutoSwipe(){
    setInterval(()=>{
        if(demoImages.length===0) return;
        currentIndex = (currentIndex+1) % demoImages.length;
        renderDemoImage();
    }, 3000);
}

// ===== TOAST =====
window.addEventListener('DOMContentLoaded', () => {
    updateDemoImages();
    startAutoSwipe();

    const urlParams = new URLSearchParams(window.location.search);
    if(urlParams.get('success') === '1'){
        const toast = document.getElementById('toast');
        const message = document.getElementById('toastMessage');
        const returnBtn = document.getElementById('returnBtn');

        message.textContent = "✅ Product updated successfully!";
        toast.style.display = "block";
        returnBtn.style.display = "inline-block";

        const prevPage = urlParams.get('prev') || 'admin.php';
        returnBtn.addEventListener('click', () => {
            window.location.href = prevPage;
        });
    }
});

// ===== Delete Extra Image =====
const deletedImagesInput = document.getElementById('deletedExtraImages');

extraPreview.addEventListener('click', e => {
    if(e.target.classList.contains('delete-extra-btn')){
        const box = e.target.closest('.preview-box');
        const imgPath = box.getAttribute('data-img');

        // Remove box from DOM
        box.remove();

        // Track deleted images
        let deleted = deletedImagesInput.value ? deletedImagesInput.value.split(',') : [];
        deleted.push(imgPath);
        deletedImagesInput.value = deleted.join(',');

        // Update demo images after deletion
        updateDemoImages();
    }
});
</script>
</body>
</html>