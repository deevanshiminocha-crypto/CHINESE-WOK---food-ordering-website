// Cart functionality
function addToCart(item, price) {
    let cart = JSON.parse(localStorage.getItem('cart')) || [];
    cart.push({ item, price });
    localStorage.setItem('cart', JSON.stringify(cart));
    alert(`${item} added to cart!`);
}

function displayCart() {
    let cart = JSON.parse(localStorage.getItem('cart')) || [];
    let cartDiv = document.getElementById('cart-items');
    let total = 0;
    cartDiv.innerHTML = '';
    cart.forEach((item, index) => {
        total += item.price;
        cartDiv.innerHTML += `<p>${item.item} - $${item.price} <button onclick="removeFromCart(${index})">Remove</button></p>`;
    });
    document.getElementById('total').textContent = total.toFixed(2);
}

function removeFromCart(index) {
    let cart = JSON.parse(localStorage.getItem('cart')) || [];
    cart.splice(index, 1);
    localStorage.setItem('cart', JSON.stringify(cart));
    displayCart();
}

// Address form
document.getElementById('address-form')?.addEventListener('submit', function(e) {
    e.preventDefault();
    let name = document.getElementById('name').value;
    let address = document.getElementById('address').value;
    let phone = document.getElementById('phone').value;
    localStorage.setItem('address', JSON.stringify({ name, address, phone }));
    window.location.href = 'confirm.html';
});

// Order summary and confirmation
function displayOrderSummary() {
    let cart = JSON.parse(localStorage.getItem('cart')) || [];
    let address = JSON.parse(localStorage.getItem('address')) || {};
    let summaryDiv = document.getElementById('order-summary');
    let total = cart.reduce((sum, item) => sum + item.price, 0);
    summaryDiv.innerHTML = `
        <h3>Items:</h3>
        <ul>${cart.map(item => `<li>${item.item} - $${item.price}</li>`).join('')}</ul>
        <p>Total: $${total.toFixed(2)}</p>
        <h3>Delivery to:</h3>
        <p>${address.name}, ${address.address}, ${address.phone}</p>
    `;
}

function confirmOrder() {
    let order = {
        cart: JSON.parse(localStorage.getItem('cart')) || [],
        address: JSON.parse(localStorage.getItem('address')) || {},
        date: new Date().toISOString()
    };
    let orders = JSON.parse(localStorage.getItem('orders')) || [];
    orders.push(order);
    localStorage.setItem('orders', JSON.stringify(orders));
    localStorage.removeItem('cart');
    localStorage.removeItem('address');
    alert('Order confirmed!');
    window.location.href = 'index.html';
}

// Admin orders display
function displayOrders() {
    let orders = JSON.parse(localStorage.getItem('orders')) || [];
    let ordersDiv = document.getElementById('orders-list');
    ordersDiv.innerHTML = orders.length ? orders.map(order => `
        <div>
            <h4>Order on ${new Date(order.date).toLocaleString()}</h4>
            <p>Items: ${order.cart.map(item => item.item).join(', ')}</p>
            <p>Address: ${order.address.name}, ${order.address.address}</p>
        </div>
    `).join('') : '<p>No orders yet.</p>';
}