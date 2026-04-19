const API = 'backend.php';

// 1. 🟢 Navigation Logic
function showPage(pageId) {
    document.querySelectorAll('.content-section').forEach(s => s.classList.remove('active'));
    const target = document.getElementById(pageId);
    if(target) {
        target.classList.add('active');
        window.scrollTo(0,0);
    }
    if(pageId === 'menu') loadMenu();
    if(pageId === 'profile') { 
        loadCart(); 
        loadOrders(); 
    }
}

// 2. 🔵 Authentication Logic
async function loginUser() {
    const email = document.getElementById('login-email').value;
    const password = document.getElementById('login-pass').value;
    const res = await fetch(`${API}?action=login`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email, password })
    });
    const data = await res.json();
    if(data.status === 'success') {
        location.reload(); 
    } else { alert(data.message); }
}

async function registerUser() {
    const name = document.getElementById('reg-name').value;
    const email = document.getElementById('reg-email').value;
    const password = document.getElementById('reg-pass').value;
    const res = await fetch(`${API}?action=register`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ name, email, password })
    });
    const data = await res.json();
    alert(data.message);
    if(data.status === 'success') showPage('login');
}

// 3. 🟠 Account Recovery Functions
async function requestToken() {
    const email = document.getElementById('fp-email').value;
    if(!email) return alert("Please enter email");
    const res = await fetch(`${API}?action=forgot_password`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email })
    });
    const data = await res.json();
    if(data.status === 'success') {
        alert("Success! Your Reset Token is: " + data.token);
        document.getElementById('reset-area').style.display = 'block';
    } else { alert(data.message); }
}

async function updatePassword() {
    const email = document.getElementById('fp-email').value;
    const token = document.getElementById('fp-token').value;
    const password = document.getElementById('fp-new-pass').value;
    const res = await fetch(`${API}?action=reset_password`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email, token, password })
    });
    const data = await res.json();
    alert(data.message);
    if(data.status === 'success') showPage('login');
}

async function findEmail() {
    const name = document.getElementById('rec-name').value;
    if(!name) return alert("Please enter your name");
    const res = await fetch(`${API}?action=recover_email`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ name })
    });
    const data = await res.json();
    const resultBox = document.getElementById('email-found-box');
    if(data.status === 'success') {
        resultBox.innerHTML = `Account Found!<br>Email: <span style="color:black">${data.email}</span>`;
    } else { resultBox.innerText = data.message; }
}

// 4. 🛵 Ordering & Payment Logic
async function placeOrder() {
    const method = document.getElementById('payment-method')?.value || "COD";
    const cartTotalText = document.getElementById('cart-total').innerText;
    const amount = parseInt(cartTotalText.replace('Total: ₹', '')) * 100;

    if (method === "UPI") {
        var options = {
            "key": "rzp_test_SVqpX0qDPRJJtn", 
            "amount": amount, 
            "currency": "INR",
            "name": "Foodie 🍔",
            "handler": function (response) {
                // Payment success hone par DB mein save karein
                saveOrderToDB(method, response.razorpay_payment_id);
            }
        };
        var rzp1 = new Razorpay(options);
        rzp1.open();
    } else {
        saveOrderToDB(method, "CASH_ON_DELIVERY");
    }
}

// Naya Integrated Function: Isse Database mein "Pending" wala issue solve hoga
async function saveOrderToDB(method, payId) {
    const res = await fetch(`${API}?action=place_order`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ payment_method: method, payment_id: payId }) 
    });
    const data = await res.json();
    if(data.status === 'success') {
        // Receipt modal mein data bharna
        document.getElementById('r-total').innerText = data.total;
        document.getElementById('r-method').innerText = method;
        document.getElementById('r-items').innerHTML = (data.items || []).map(i => 
            `<div>${i.name} - ₹${i.price}</div>`
        ).join('');
        document.getElementById('receipt-modal').style.display = 'block';
        loadCart(); // Cart clear karna
    } else {
        alert(data.message);
    }
}

// 5. 🟡 Data Loading
async function loadMenu() {
    const res = await fetch(`${API}?action=get_menu`);
    const foods = await res.json();
    document.getElementById('food-list').innerHTML = foods.map(f => `
        <div class="food-card">
            <img src="${f.image_url}" onerror="this.src='https://via.placeholder.com/150'">
            <div style="padding:15px;">
                <h3>${f.name}</h3><p>₹${f.price}</p>
                <button class="btn-main" onclick="addToCart(${f.id})">Add to Cart</button>
            </div>
        </div>`).join('');
}

async function loadCart() {
    const res = await fetch(`${API}?action=get_cart`);
    const cart = await res.json();
    const container = document.getElementById('cart-container');
    if(!container) return;
    if(cart.length === 0) {
        container.innerHTML = "<p>Your cart is empty.</p>";
        document.getElementById('cart-total').innerText = "Total: ₹0";
        return;
    }
    container.innerHTML = cart.map(i => `<div>${i.name} - ₹${i.price}</div>`).join('');
    const total = cart.reduce((s, i) => s + parseFloat(i.price), 0);
    document.getElementById('cart-total').innerText = "Total: ₹" + total;
}

async function loadOrders() {
    const res = await fetch(`${API}?action=get_orders`);
    const orders = await res.json();
    const list = document.getElementById('orders-list');
    const currentTime = new Date();

    list.innerHTML = orders.map(o => {
        const deliveryTime = new Date(o.delivery_date);
        const status = (currentTime >= deliveryTime) ? 
            "<span style='color:green;'>✅ Delivery Successful</span>" : 
            "<span style='color:orange;'>🛵 On the way...</span>";

        return `
            <div class="auth-card" style="margin-bottom:10px;">
                <p><strong>Order #${o.id}</strong> | ₹${o.total_amount}</p>
                <p>${status}</p>
                <small>Est. Delivery: ${o.delivery_date}</small>
            </div>`;
    }).join('');
}

async function addToCart(pid) {
    const res = await fetch(`${API}?action=add_to_cart`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ product_id: pid })
    });
    const data = await res.json();
    alert(data.message);
}

// 6. 🔴 Initialization
async function checkAuth() {
    const res = await fetch(`${API}?action=check_auth`);
    const data = await res.json();
    const nav = document.getElementById('navbar');
    if(data.isLoggedIn) {
        nav.innerHTML = `<a onclick="showPage('home')">Home</a><a onclick="showPage('menu')">Menu</a><a onclick="showPage('profile')">Profile</a><a onclick="logout()">Logout (${data.user.name})</a>`;
    } else {
        nav.innerHTML = `<a onclick="showPage('home')">Home</a><a onclick="showPage('login')">Login</a><a onclick="showPage('register')">Register</a>`;
    }
}

async function logout() { await fetch(`${API}?action=logout`); location.reload(); }
function closeReceipt() { document.getElementById('receipt-modal').style.display = 'none'; showPage('home'); }

window.onload = () => { checkAuth(); showPage('home'); };