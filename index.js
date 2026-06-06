document.addEventListener("DOMContentLoaded", function () {
  const customerSearchInput = document.getElementById("customer-search-input");
  const customerResultsDiv = document.getElementById("customer-results");
  const productSearchInput = document.getElementById("product-search-input");
  const productResultsDiv = document.getElementById("product-results");

  // NEW: Discount Modal elements
  const discountSearchInput = document.getElementById(
    "discount-product-search-input"
  );
  const discountResultsDiv = document.getElementById(
    "discount-product-results"
  );
  const discountTableBody = document.getElementById("discount-table-body");
  const discountPercentInput = document.getElementById("flat_discount_percent");
  const addDiscountedItemsBtn = document.getElementById(
    "add-discounted-items-btn"
  );

  // This is the new customer search function
  function performCustomerSearch() {
    const query = customerSearchInput.value.trim();
    if (query.length < 2) {
      customerResultsDiv.innerHTML = "";
      return;
    }

    fetch(`search_customers.php?query=${encodeURIComponent(query)}`)
      .then((response) => response.json())
      .then((customers) => {
        customerResultsDiv.innerHTML = "";
        if (customers.length > 0) {
          customers.forEach((customer) => {
            const customerItem = document.createElement("a");
            customerItem.href = `index.php?customer_id=${customer.data}`; // Correctly uses 'data' for the ID
            customerItem.classList.add(
              "list-group-item",
              "list-group-item-action"
            );
            customerItem.innerHTML = `<strong>${customer.value}</strong>`; // Correctly uses 'value' for the name
            customerResultsDiv.appendChild(customerItem);
          });
        } else {
          customerResultsDiv.innerHTML =
            '<div class="alert alert-info">No customers found. Click search to add.</div>';
        }
      })
      .catch((error) => {
        customerResultsDiv.innerHTML =
          '<div class="alert alert-danger">Error searching for customers.</div>';
        console.error("Error:", error);
      });
  }

  // This is the product search function, updated to display all new info
  function performProductSearch() {
    const query = productSearchInput.value.trim();
    if (query.length < 2) {
      productResultsDiv.innerHTML = "";
      return;
    }

    fetch(`search_products.php?q=${encodeURIComponent(query)}`)
      .then((response) => response.json())
      .then((products) => {
        productResultsDiv.innerHTML = "";
        if (products.length > 0) {
          products.forEach((product) => {
            const customerId = "<?php echo $customer_id; ?>";
            // Redirect to itself with product_query to trigger the PHP table rendering
            const productItem = document.createElement("a");
            productItem.href = `index.php?${
              customerId ? "customer_id=" + customerId + "&" : ""
            }product_query=${encodeURIComponent(product.name)}`;

            productItem.classList.add(
              "list-group-item",
              "list-group-item-action"
            );

            // Build the display string with all the new data
            let displayContent = `<strong>${product.name}</strong>`;
            displayContent += `<br><small>Retail: $${product.retail_price} | Wholesale: $${product.wholesale_price}`;

            if (product.category_name) {
              displayContent += ` | Category: ${product.category_name}`;
            }
            displayContent += `</small>`;

            productItem.innerHTML = displayContent;
            productResultsDiv.appendChild(productItem);
          });
        } else {
          productResultsDiv.innerHTML =
            '<div class="alert alert-info">No products found. Click search to add.</div>';
        }
      })
      .catch((error) => {
        productResultsDiv.innerHTML =
          '<div class="alert alert-danger">Error searching for products.</div>';
        console.error("Error:", error);
      });
  }

  customerSearchInput.addEventListener("keyup", performCustomerSearch);
  productSearchInput.addEventListener("keyup", performProductSearch);

  // --- JavaScript for SKU, Category, and Supplier generation ---

  // For the "No products found" form
  const productNameInputNoResults = document.getElementById(
    "new_product_name_no_results"
  );
  const productSkuInputNoResults = document.getElementById(
    "new_product_sku_no_results"
  );

  // For the modal
  const productNameInputModal = document.getElementById("modal_product_name");
  const productSkuInputModal = document.getElementById("modal_product_sku");

  function generateSku(event) {
    const name = event.target.value;
    const sku = name
      .toLowerCase()
      .replace(/\s+/g, "-")
      .replace(/[^a-z0-9-]/g, "");

    // This will work for both the modal and the "no results" form
    if (
      event.target === productNameInputNoResults &&
      productSkuInputNoResults
    ) {
      productSkuInputNoResults.value = sku;
    } else if (event.target === productNameInputModal && productSkuInputModal) {
      productSkuInputModal.value = sku;
    }
  }

  if (productNameInputNoResults) {
    productNameInputNoResults.addEventListener("input", generateSku);
  }

  if (productNameInputModal) {
    productNameInputModal.addEventListener("input", generateSku);
  }

  // ==========================================================
  // === DISCOUNT MODAL (LIST PRICE ONLY + AJAX UPDATE) ========
  // ==========================================================

  // Array to hold products selected in the discount modal
  let discountedProducts = [];

  function updateDiscountTable() {
    const discount = parseFloat(discountPercentInput.value) / 100 || 0;
    discountTableBody.innerHTML = "";
    let hasItems = false;

    discountedProducts.forEach((product, index) => {
      hasItems = true;
      const priceUsed = parseFloat(product.list_price) || 0;
      const quantity = parseInt(product.quantity) || 1;
      const finalPrice = priceUsed * (1 - discount);

      const row = `
   <tr data-product-id="${product.product_id}" data-index="${index}">
       <td>${product.name}</td>
       <td>
           <input type="number" step="0.5" value="${priceUsed.toFixed(2)}"
               class="form-control form-control-sm list-price-input"
               data-product-id="${product.product_id}"
               data-index="${index}" style="width:90px;">
       </td>
       <td>
           <input type="number" value="${quantity}" min="1"
               class="form-control form-control-sm qty-input-discount"
               data-index="${index}" style="width:70px;">
       </td>
       <td class="fw-bold text-success"
           data-final-price="${finalPrice.toFixed(2)}">
           $${finalPrice.toFixed(2)}
       </td>
       <td>
           <button type="button" class="btn btn-danger btn-sm remove-discount-item"
               data-index="${index}"><i class="fas fa-trash"></i></button>
       </td>
   </tr>
`;
      discountTableBody.innerHTML += row;
    });

    addDiscountedItemsBtn.disabled = !hasItems;
  }

  function performDiscountProductSearch() {
    const query = discountSearchInput.value.trim();
    if (query.length < 2) {
      discountResultsDiv.innerHTML = "";
      return;
    }

    fetch(`search_products.php?q=${encodeURIComponent(query)}`)
      .then((response) => response.json())
      .then((products) => {
        discountResultsDiv.innerHTML = "";
        const resultGroup = document.createElement("div");
        resultGroup.classList.add("list-group");

        if (products.length > 0) {
          products.forEach((product) => {
            // Fallback if list_price is not returned
            const listPrice = parseFloat(product.list_price) || 0;
            const stock = product.stock ?? "N/A";

            const productItem = document.createElement("a");
            productItem.href = "#";
            productItem.classList.add(
              "list-group-item",
              "list-group-item-action",
              "add-to-discount-list"
            );
            productItem.setAttribute(
              "data-product",
              JSON.stringify({
                product_id: product.product_id,
                name: product.name,
                list_price: listPrice,
                stock: stock,
              })
            );

            productItem.innerHTML = `
               <strong>${product.name}</strong>
               <span class="badge bg-secondary ms-2">Stock: ${stock}</span><br>
               <small>List Price: $${listPrice.toFixed(2)}</small>
           `;
            resultGroup.appendChild(productItem);
          });
        } else {
          resultGroup.innerHTML =
            '<div class="alert alert-info m-0">No products found.</div>';
        }
        discountResultsDiv.appendChild(resultGroup);
      })
      .catch((err) => {
        console.error("Search error:", err);
        discountResultsDiv.innerHTML =
          '<div class="alert alert-danger m-0">Error loading products.</div>';
      });
  }

  // Add product to discount list
  discountResultsDiv.addEventListener("click", function (event) {
    const item = event.target.closest(".add-to-discount-list");
    if (!item) return;

    event.preventDefault();
    const productData = JSON.parse(item.getAttribute("data-product"));
    const existingIndex = discountedProducts.findIndex(
      (p) => p.product_id === productData.product_id
    );

    if (existingIndex > -1) {
      discountedProducts[existingIndex].quantity += 1;
    } else {
      discountedProducts.push({
        product_id: productData.product_id,
        name: productData.name,
        list_price: parseFloat(productData.list_price) || 0,
        quantity: 1,
      });
    }

    updateDiscountTable();
    discountSearchInput.value = "";
    discountResultsDiv.innerHTML = "";
  });

  // Update discount table on discount % change
  discountPercentInput.addEventListener("input", updateDiscountTable);

  // Listen for qty or price change
  discountTableBody.addEventListener("change", function (event) {
    const target = event.target;
    const index = target.getAttribute("data-index");

    if (target.classList.contains("qty-input-discount")) {
      discountedProducts[index].quantity = parseInt(target.value) || 1;
      updateDiscountTable();
    }

    if (target.classList.contains("list-price-input")) {
      const newPrice = parseFloat(target.value) || 0;
      const productId = target.getAttribute("data-product-id");

      discountedProducts[index].list_price = newPrice;
      updateDiscountTable();

      // AJAX update to DB
      fetch("update_list_price.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: `product_id=${productId}&list_price=${newPrice}`,
      })
        .then((res) => res.text())
        .then((msg) => console.log("List price updated:", msg))
        .catch((err) => console.error("Update error:", err));
    }
  });

  // Remove product from discount list
  discountTableBody.addEventListener("click", function (event) {
    const removeBtn = event.target.closest(".remove-discount-item");
    if (!removeBtn) return;

    const index = removeBtn.getAttribute("data-index");
    discountedProducts.splice(index, 1);
    updateDiscountTable();
  });

  // Submit discounted items to main cart
  addDiscountedItemsBtn.addEventListener("click", function () {
    if (discountedProducts.length === 0) return;

    const form = document.createElement("form");
    form.method = "POST";
    form.action = "index.php";

    const actionInput = document.createElement("input");
    actionInput.type = "hidden";
    actionInput.name = "action";
    actionInput.value = "add_items_with_discount";
    form.appendChild(actionInput);

    const discount = parseFloat(discountPercentInput.value) / 100 || 0;

    discountedProducts.forEach((product) => {
      const finalPrice = (product.list_price || 0) * (1 - discount);
      const discountPercent = (discount * 100).toFixed(0);

      [
        ["product_id[]", product.product_id],
        ["name[]", `${product.name} (${discountPercent}% Off)`],
        ["calculated_price[]", finalPrice.toFixed(2)],
        ["quantity[]", product.quantity],
      ].forEach(([name, value]) => {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = value;
        form.appendChild(input);
      });
    });

    document.body.appendChild(form);
    form.submit();
  });

  // Bind search input
  discountSearchInput.addEventListener("keyup", performDiscountProductSearch);

  // ==========================================================
  // === END DISCOUNT MODAL ==================================
  // ==========================================================

  // --- Real-time total calculation function and form submission ---
  document
    .querySelectorAll(".price-input, .qty-input, .type-select")
    .forEach((input) => {
      input.addEventListener("input", function () {
        const row = this.closest("tr");
        const priceInput = row.querySelector(".price-input");
        const qtyInput = row.querySelector(".qty-input");
        const totalDisplay = row.querySelector(".item-total-display");

        const price = parseFloat(priceInput.value);
        const quantity = parseInt(qtyInput.value);

        if (!isNaN(price) && !isNaN(quantity)) {
          const total = price * quantity;
          totalDisplay.textContent = `$${total.toFixed(2)}`;
        }

        updateGrandSubtotal();
      });
    });

  function updateGrandSubtotal() {
    let grandTotal = 0;
    document
      .querySelectorAll("#cart-table-body .item-total-display")
      .forEach((totalElement) => {
        const totalString = totalElement.textContent
          .replace("$", "")
          .replace(/,/g, "");
        const parsedTotal = parseFloat(totalString);
        if (!isNaN(parsedTotal)) {
          grandTotal += parsedTotal;
        }
      });
    document.getElementById(
      "grand-subtotal"
    ).textContent = `$${grandTotal.toFixed(2)}`;
  }

  // Initial grand total calculation on page load
  updateGrandSubtotal();
});
// ===== Enter-key "instant add" handler (paste inside your DOMContentLoaded callback) =====
(function () {
  const customerInput = document.getElementById("customer-search-input");
  const productInput = document.getElementById("product-search-input");
  const noResultsProductInput = document.getElementById(
    "new_product_name_no_results"
  );
  const modalProductInput = document.getElementById("modal_product_name");

  // Helper: find a form that contains input[name="action"] with a specific value
  function findFormByActionValue(actionValue) {
    return (
      Array.from(document.forms).find((frm) => {
        const a = frm.querySelector("input[name='action']");
        return a && a.value === actionValue;
      }) || null
    );
  }

  // Submit a small POST form (used when add form isn't present on page)
  function postToIndex(dataObj) {
    const f = document.createElement("form");
    f.method = "POST";
    f.action = "index.php";
    for (const key in dataObj) {
      const inp = document.createElement("input");
      inp.type = "hidden";
      inp.name = key;
      inp.value = dataObj[key];
      f.appendChild(inp);
    }
    document.body.appendChild(f);
    f.submit();
  }

  if (customerInput) {
    customerInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        const q = this.value.trim();
        if (!q) return;

        // If server-rendered "add customer" form exists, submit that
        const addCustForm = findFormByActionValue("add_customer_instant");
        if (addCustForm) {
          // If it has a new_customer_name input, update it then submit
          const nameInp = addCustForm.querySelector(
            "input[name='new_customer_name']"
          );
          if (nameInp) nameInp.value = q;
          addCustForm.submit();
          return;
        }

        // Otherwise create a minimal POST to add customer instantly
        postToIndex({ action: "add_customer_instant", new_customer_name: q });
      }
    });
  }

  if (productInput) {
    productInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        const q = this.value.trim();
        if (!q) return;

        // If a visible "add product" form exists, fill its new_product_name (if present) and submit
        const addProdForm = findFormByActionValue("add_product_instant");
        if (addProdForm) {
          const nameInp = addProdForm.querySelector(
            "input[name='new_product_name']"
          );
          if (nameInp) nameInp.value = q;
          addProdForm.submit();
          return;
        }

        // Otherwise create a minimal POST to add product instantly (server will generate SKU if empty)
        postToIndex({ action: "add_product_instant", new_product_name: q });
      }
    });
  }

  // If user presses Enter inside the "no results" product name input (the form is present), submit the form
  if (noResultsProductInput) {
    noResultsProductInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        const frm = this.closest("form");
        if (frm) frm.submit();
      }
    });
  }

  // Modal product name: pressing Enter should submit the modal form
  if (modalProductInput) {
    modalProductInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        const frm = this.closest("form");
        if (frm) frm.submit();
      }
    });
  }
})();
