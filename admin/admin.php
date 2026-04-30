<?php
session_start();
include '../dbconnect.php'; 


?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>FurniHome Admin</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
body{margin:0;font-family:"Segoe UI",sans-serif;background:#f9f9f9;}
.admin-dashboard{display:flex;min-height:100vh;}
.sidebar{width:220px;background:#2c2c2c;color:#fff;padding:20px;}
.logo{display:flex;align-items:center;gap:10px;font-size:20px;font-weight:700;margin-bottom:20px;color:#fff;}
.logo i{font-size:24px;color:#f97316;}
.sidebar nav a{display:block;color:#fff;text-decoration:none;margin-bottom:12px;font-weight:500;}
.sidebar nav a.active,.sidebar nav a:hover{color:#f97316;}
.main-content{flex:1;padding:30px;}
.top-bar{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;}
.top-bar h1{font-size:24px;color:#111;}
.admin-user{font-size:14px;color:#666;}
.product-controls{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;}
.product-controls input{flex:1;padding:10px;border-radius:30px;border:1px solid #ddd;background:#f3f4f6;font-size:15px;margin-right:20px;}
.control-buttons button{padding:10px 16px;border:none;border-radius:30px;background-color:#f97316;color:white;font-weight:500;cursor:pointer;margin-left:10px;}
.control-buttons button:hover{background-color:#e65c00;}
.product-table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden;}
.product-table th,.product-table td{padding:12px;border-bottom:1px solid #eee;text-align:left;}
.product-table th{background:#f3f4f6;font-weight:600;}
.product-table td img{border-radius:6px;}
.product-table td button{background:none;border:none;font-size:16px;cursor:pointer;}
.add-form{background:#fff;padding:20px;border-radius:8px;margin-top:20px;}
.add-form h2{margin-bottom:15px;}
.add-form input, .add-form select{width:100%;padding:10px;margin-bottom:10px;border:1px solid #ddd;border-radius:6px;}
.add-form button{padding:10px 16px;border:none;border-radius:6px;background-color:#f97316;color:white;font-weight:500;cursor:pointer;}
.add-form button:hover{background-color:#e65c00;}
</style>
</head>
<body>

<div class="admin-dashboard">
  <aside class="sidebar">
    <div class="logo"><i class="fa-solid fa-house"></i>FurniHome Admin</div>
    <nav>
      <a href="#" class="active">Manage Products</a>
      <a href="#">Orders</a>
      <a href="#">Members</a>
      <a href="#">Settings</a>
    </nav>
  </aside>

  <main class="main-content">
    <div class="top-bar">
      <h1>All Products</h1>
      <div class="admin-user">Welcome, Admin</div>
    </div>

    <div class="product-controls">
      <form method="get" style="flex:1; display:flex;">
        <input type="text" name="search" placeholder="Search products..." value="<?php echo isset($_GET['search'])?htmlspecialchars($_GET['search']):''; ?>">
        <button type="submit" style="display:none;"></button>
      </form>
      <div class="control-buttons">
        <button onclick="document.getElementById('addForm').style.display='block'">Add Product</button>
        <button>Export</button>
      </div>
    </div>

    <table class="product-table">
      <thead>
        <tr>
          <th>Photo</th>
          <th>ID</th>
          <th>Name</th>
          <th>Category</th>
          <th>Price</th>
          <th>Stock</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
<?php
$search = isset($_GET['search'])?$_GET['search']:'';
$sql = "SELECT * FROM product";
if(!empty($search)){
    $sql .= " WHERE product_name LIKE :search OR category LIKE :search";
}
$stmt = $conn->prepare($sql);
if(!empty($search)){
    $stmt->bindValue(':search',"%$search%");
}
$stmt->execute();
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

if($products){
    foreach($products as $row){
        echo "<tr>";
        echo "<td><img src='../".htmlspecialchars($row['image_path'])."' width='60'></td>";
        echo "<td>".htmlspecialchars($row['id'])."</td>";
        echo "<td>".htmlspecialchars($row['product_name'])."</td>";
        echo "<td>".htmlspecialchars($row['category'])."</td>";
        echo "<td>RM".number_format($row['price'],2)."</td>";
        echo "<td>".htmlspecialchars($row['stock'])."</td>"; // display stock
        echo "<td>
              <a href='edit_product.php?id=".$row['id']."' style='color:blue;margin-right:10px;'>✏️</a>
              <form action='delete_product.php' method='post' onsubmit=\"return confirm('Delete this product?');\" style='display:inline;'>
                <input type='hidden' name='id' value='".$row['id']."'>
                <input type='hidden' name='image_path' value='".$row['image_path']."'>
                <button type='submit' style='color:red;background:none;border:none;'>🗑</button>
              </form>
              </td>";
        echo "</tr>";
    }
}else{
    echo "<tr><td colspan='7'>No products found.</td></tr>";
}
?>
      </tbody>
    </table>

    <!-- ===== Add Product Form ===== -->
    <div class="add-form" id="addForm" style="display:none;">
      <h2>Add New Product</h2>
      <form action="add_product.php" method="post" enctype="multipart/form-data">
        <input type="text" name="product_name" placeholder="Product Name" required>

        <select name="category" id="category" required onchange="toggleSubCategory()">
          <option value="">Select Category</option>
<option value="sofa">Sofa</option>
<option value="bedroom">Bed Frame</option>
<option value="dining">Dining Table</option>
<option value="desk">Desk</option>
<option value="slideboard">Slideboard</option>
<option value="sidetable">Side Table</option>
        </select>

<label>Sub Category:</label>
<select name="sub_category" required>
    <option value="">-- Select Subcategory --</option>

    <option value="1-seater">1 Seater</option>
    <option value="2-seater">2 Seater</option>
    <option value="3-seater">3 Seater</option>
    <option value="4-seater">4 Seater</option>
    <option value="ottoman">Ottoman</option>
    <option value="recliner">Recliner</option>
    <option value="sectionals">Sectionals</option>
</select>

        <input type="number" step="0.01" name="price" placeholder="Price" required>
        <input type="number" name="stock" placeholder="Stock Quantity" min="0" required>
        <input type="file" name="image" required>
        <button type="submit">Save Product</button>
      </form>
    </div>

  </main>
</div>

<script>
function toggleSubCategory() {
  var category = document.getElementById("category").value;
  var subBox = document.getElementById("subCategoryBox");
  if (category === "Sofa") {
    subBox.style.display = "block";
  } else {
    subBox.style.display = "none";
  }
}
</script>
</body>
</html>