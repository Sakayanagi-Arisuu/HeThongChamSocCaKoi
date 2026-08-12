// D:\Xampp\htdocs\HeThongChamSocCaKoi\assets\js\shop\products.js

/* =========================================
   CẤU HÌNH & STATE
   ========================================= */
let state = {
    page: 1,
    per_page: 12,
    q: '',
    category: '',
    order_by: window.role === 'Customer' ? 'recommend' : 'ProductID',
    order_dir: 'DESC',
    stockFilter: 'all', // 'all' | 'low' | 'out'
    // Mới thêm: Bộ lọc nâng cao
    location: '',
    min_price: '',
    max_price: ''
};

const LOW_STOCK_THRESHOLD = 10;

// Danh sách 63 tỉnh thành Việt Nam
// 5 Thành phố trực thuộc TW đặt lên đầu (ghi tắt TP.)
// Các tỉnh còn lại sắp xếp theo Alpha (ghi rõ tên)
const VIETNAM_LOCATIONS = [
    "TP. Hồ Chí Minh", "Hà Nội", "TP. Đà Nẵng", "TP. Hải Phòng", "TP. Cần Thơ",
    "An Giang", "Bà Rịa - Vũng Tàu", "Bắc Giang", "Bắc Kạn", "Bạc Liêu", "Bắc Ninh", "Bến Tre",
    "Bình Định", "Bình Dương", "Bình Phước", "Bình Thuận", "Cà Mau", "Cao Bằng", "Đắk Lắk",
    "Đắk Nông", "Điện Biên", "Đồng Nai", "Đồng Tháp", "Gia Lai", "Hà Giang", "Hà Nam",
    "Hà Tĩnh", "Hải Dương", "Hậu Giang", "Hòa Bình", "Hưng Yên", "Khánh Hòa", "Kiên Giang",
    "Kon Tum", "Lai Châu", "Lâm Đồng", "Lạng Sơn", "Lào Cai", "Long An", "Nam Định",
    "Nghệ An", "Ninh Bình", "Ninh Thuận", "Phú Thọ", "Phú Yên", "Quảng Bình", "Quảng Nam",
    "Quảng Ngãi", "Quảng Ninh", "Quảng Trị", "Sóc Trăng", "Sơn La", "Tây Ninh", "Thái Bình",
    "Thái Nguyên", "Thanh Hóa", "Thừa Thiên Huế", "Tiền Giang", "Trà Vinh", "Tuyên Quang",
    "Vĩnh Long", "Vĩnh Phúc", "Yên Bái"
];

// State cho form modal (admin)
let productFormState = {
    mode: 'add',
    productId: null,
    newMediaFiles: [],
    mediaToDelete: []
};

// --- MỚI THÊM: State cho modal xóa ---
let deleteProductId = null;

// Dữ liệu banner (Mô phỏng React code)
const BANNER_SLIDES = [
    {
      id: 1,
      image: "https://scontent-sin6-1.xx.fbcdn.net/v/t1.15752-9/599531795_2066497187484191_4953309915684274129_n.png?_nc_cat=111&ccb=1-7&_nc_sid=9f807c&_nc_eui2=AeGWyV4HoLJkt9W8W3tVZQC6uoKbnJVHwUG6gpuclUfBQU0vYVUhrfNy3nsAAt9hXjMRffGGsNvqr-V5kstOcwjr&_nc_ohc=4ex6CPPBJVEQ7kNvwF38w-w&_nc_oc=AdlvsnCFQi2YCLeE12MX4QOahoJuLhfb8zbV6GlSD0rw7r1xNicWzg2sZHa4mLYyquEuMJJ5rk2MSmSIajsR1qRb&_nc_zt=23&_nc_ht=scontent-sin6-1.xx&oh=03_Q7cD4AFfXOmhkNWXzps0_sqLXkrQXxc_kP4KE3ASWc__ydBJNw&oe=6971D837",
      tag: "HOT DEAL",
      title: "Thức Ăn Dinh Dưỡng\nCho Cá Koi",
      desc: "Công thức đặc biệt giúp cá khỏe mạnh, lên màu đẹp tự nhiên.",
      color: "bg-orange-500"
    },
    {
      id: 2,
      image: "https://scontent-sin6-1.xx.fbcdn.net/v/t1.15752-9/600389209_2059049507967956_3405056853546323073_n.png?stp=dst-png_s552x414&_nc_cat=111&ccb=1-7&_nc_sid=0024fc&_nc_eui2=AeEff_bBq4D8Sq6ijTSnOEIdJByX1QH5M7YkHJfVAfkztjZcO34fjUXzrqAdNkfbAHrCafZUr0xTpgH68y_YQaNf&_nc_ohc=1ErpKif1bqkQ7kNvwHAx0g2&_nc_oc=AdlKdB6D7p5emfabVA2C23XhqLn7t5R8Cs59D9SlEFnb49a4gI4hNL-BxRK4LFpI5V2TU6SAqT5R85JvS36VqHuY&_nc_ad=z-m&_nc_cid=0&_nc_zt=23&_nc_ht=scontent-sin6-1.xx&oh=03_Q7cD4AFJZAsaY-fWNTcTNxL7jJS38d8g6WsESdMagGg2zBtloQ&oe=6971B9DC",
      tag: "NEW ARRIVAL",
      title: "Hệ Thống Lọc Nước\nThế Hệ Mới",
      desc: "Giữ nước hồ luôn trong vắt, đảm bảo môi trường sống tốt nhất.",
      color: "bg-blue-500"
    },
    {
      id: 3,
      image: "https://scontent-sin6-3.xx.fbcdn.net/v/t1.15752-9/599234496_1172452878337713_8966145313675080192_n.png?_nc_cat=110&ccb=1-7&_nc_sid=9f807c&_nc_eui2=AeGrNbALwzqGOvFtqQwRf_BgJPDhZHFNaegk8OFkcU1p6G9nppv7fVnNVv_-xwrrPVUIWsFvf9nj7BatmuUZJk5i&_nc_ohc=XMIMUoMUbREQ7kNvwHXhdeB&_nc_oc=AdkV_4mPf4z6U4EdQjmBCXNfJlCeYiztgB-HiJTgIzmwb6FOwIdpEgZXvJjpt_iAJvmEKH2nS5KajAP2GYh1YPHH&_nc_zt=23&_nc_ht=scontent-sin6-3.xx&oh=03_Q7cD4AHt2dl5pH2K_Pu5rBrIbm4wvRiI8kChkrkmBgBxzuJ9nQ&oe=6971CD84",
      tag: "PREMIUM KOI",
      title: "Bộ Sưu Tập Koi Nhật\nNhập Khẩu",
      desc: "Tuyển chọn những chú cá Koi đẹp nhất từ các trại danh tiếng.",
      color: "bg-rose-500"
    }
];

/* =========================================
   MAIN INITIALIZATION
   ========================================= */
document.addEventListener('DOMContentLoaded', () => {
    // 1. Khởi tạo Icons
    if (window.lucide) window.lucide.createIcons();

    hydrateMarketStateFromUrl();

    // 2. Render danh sách tỉnh thành (Custom Dropdown)
    renderLocationOptions();

    // 3. Load dữ liệu chính
    if (document.getElementById('products-grid')) {
        bindToolbar();
        bindQuickFilters();
        loadCategories();
        loadProducts();
    }

    // 4. Khởi tạo Banner (chỉ trang khách)
    if (document.getElementById('banner-carousel')) {
        initBannerCarousel();
    }

    // 5. Khởi tạo Modal Form (chỉ trang admin)
    initProductFormUI();
});

/* =========================================
   HELPER: RENDER CUSTOM LOCATION DROPDOWN
   ========================================= */
function renderLocationOptions() {
    const select = document.getElementById('location-filter');
    if (!select) return;

    // 1. Populate native options (để giữ logic cũ)
    const defaultOption = '<option value="">Tất cả vị trí</option>';
    const optionsHtml = VIETNAM_LOCATIONS.map(loc => `<option value="${loc}">${loc}</option>`).join('');
    select.innerHTML = defaultOption + optionsHtml;

    // 2. TẠO CUSTOM DROPDOWN (Để fix lỗi hiển thị tràn màn hình)
    // Ẩn select gốc
    select.style.display = 'none';

    // Tạo Wrapper
    const wrapper = document.createElement('div');
    wrapper.className = 'relative w-full custom-location-dropdown';
    
    // Tạo nút hiển thị (Trigger)
    const trigger = document.createElement('div');
    trigger.className = 'w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm flex justify-between items-center cursor-pointer hover:border-sky-500 transition-colors';
    trigger.innerHTML = `
        <span class="truncate select-value text-slate-700">Tất cả vị trí</span>
        <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400"></i>
    `;

    // Tạo danh sách (Dropdown List)
    const dropdown = document.createElement('div');
    dropdown.className = 'absolute top-full left-0 w-full bg-white border border-slate-200 rounded-xl shadow-xl z-50 mt-1 hidden animate-fade-in';
    dropdown.style.maxHeight = '250px'; // Giới hạn chiều cao
    dropdown.style.overflowY = 'auto';  // Có thanh cuộn

    // Render Items
    const allItem = document.createElement('div');
    allItem.className = 'px-3 py-2 hover:bg-sky-50 cursor-pointer text-sm text-slate-700 font-medium border-b border-slate-100';
    allItem.textContent = 'Tất cả vị trí';
    allItem.onclick = () => selectItem('', 'Tất cả vị trí');
    dropdown.appendChild(allItem);

    VIETNAM_LOCATIONS.forEach(loc => {
        const item = document.createElement('div');
        item.className = 'px-3 py-2 hover:bg-sky-50 cursor-pointer text-sm text-slate-600';
        item.textContent = loc;
        item.onclick = () => selectItem(loc, loc);
        dropdown.appendChild(item);
    });

    // Thêm vào DOM
    wrapper.appendChild(trigger);
    wrapper.appendChild(dropdown);
    select.parentNode.insertBefore(wrapper, select);

    // Re-init icon trong trigger
    if (window.lucide) window.lucide.createIcons();

    // Logic Toggle
    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        // Đóng các dropdown khác nếu có
        document.querySelectorAll('.custom-location-dropdown .hidden').forEach(el => {
            if (el !== dropdown) el.classList.add('hidden');
        });
        dropdown.classList.toggle('hidden');
    });

    // Logic chọn item
    function selectItem(value, text) {
        // Cập nhật text hiển thị
        trigger.querySelector('.select-value').textContent = text;
        trigger.querySelector('.select-value').classList.add('font-semibold', 'text-sky-600');
        
        // Cập nhật giá trị cho select gốc
        select.value = value;
        
        // Kích hoạt sự kiện change thủ công để loadProducts() chạy
        const event = new Event('change');
        select.dispatchEvent(event);
        
        // Đóng dropdown
        dropdown.classList.add('hidden');
    }

    // Đóng khi click ra ngoài
    document.addEventListener('click', (e) => {
        if (!wrapper.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });
}

/* =========================================
   UI HELPERS (TOAST & ICONS)
   ========================================= */
function toast(message, type = 'success') {
    let stack = document.getElementById('toast-stack');
    if (!stack) return; // Nếu không có stack thì thôi

    const colors = {
        success: 'border-l-emerald-500 text-emerald-800',
        error: 'border-l-rose-500 text-rose-800',
        warn: 'border-l-amber-500 text-amber-800'
    };
    
    const icon = type === 'success' ? 'check-circle' : type === 'error' ? 'x-circle' : 'alert-triangle';
    const colorClass = colors[type] || colors.success;

    const item = document.createElement('div');
    item.className = `flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border border-opacity-20 animate-slide-in-right bg-white/95 backdrop-blur-sm border-l-4 ${colorClass}`;
    item.innerHTML = `
        <i data-lucide="${icon}" class="w-5 h-5"></i>
        <span class="text-sm font-semibold">${message}</span>
        <button onclick="this.parentElement.remove()" class="ml-auto text-slate-400 hover:text-slate-600"><i data-lucide="x" class="w-3 h-3"></i></button>
    `;

    stack.appendChild(item);
    if(window.lucide) window.lucide.createIcons();

    setTimeout(() => {
        item.style.opacity = '0';
        item.style.transform = 'translateX(100%)';
        item.style.transition = 'all 0.3s ease';
    }, 3000);
    setTimeout(() => item.remove(), 3400);
}

/* =========================================
   BANNER CAROUSEL LOGIC
   ========================================= */
let currentSlide = 0;
let slideInterval;

function initBannerCarousel() {
    const container = document.getElementById('banner-slides-container');
    const indicators = document.getElementById('banner-indicators');
    if(!container || !indicators) return;

    // Render HTML
    container.innerHTML = BANNER_SLIDES.map((slide, index) => `
        <div class="slide-item absolute inset-0 transition-opacity duration-1000 ease-in-out ${index === 0 ? 'opacity-100 z-10' : 'opacity-0 z-0'}" data-index="${index}">
            <img src="${slide.image}" class="w-full h-full object-cover" alt="Banner" loading="${index === 0 ? 'eager' : 'lazy'}" decoding="async" fetchpriority="${index === 0 ? 'high' : 'auto'}" />
            <div class="absolute inset-0 bg-gradient-to-r from-slate-900/90 via-slate-900/40 to-transparent flex items-center p-8 md:p-12">
                <div class="max-w-lg slide-content transition-all duration-700 ${index === 0 ? 'translate-y-0 opacity-100' : 'translate-y-4 opacity-0'}">
                    <span class="inline-block px-3 py-1 ${slide.color} text-white text-xs font-bold rounded-full mb-3 shadow-lg">
                        ${slide.tag}
                    </span>
                    <h2 class="text-3xl md:text-5xl font-bold text-white mb-2 leading-tight whitespace-pre-line">
                        ${slide.title}
                    </h2>
                    <p class="text-slate-200 text-sm mb-6 max-w-sm">
                        ${slide.desc}
                    </p>
     
                </div>
            </div>
        </div>
    `).join('');

    indicators.innerHTML = BANNER_SLIDES.map((_, idx) => `
        <button onclick="goToSlide(${idx})" class="indicator-dot h-2 rounded-full transition-all duration-300 ${idx === 0 ? 'w-8 bg-white' : 'w-2 bg-white/50 hover:bg-white/80'}"></button>
    `).join('');

    // Events
    document.getElementById('banner-prev').onclick = () => {
        const next = (currentSlide - 1 + BANNER_SLIDES.length) % BANNER_SLIDES.length;
        goToSlide(next);
    };
    document.getElementById('banner-next').onclick = () => {
        const next = (currentSlide + 1) % BANNER_SLIDES.length;
        goToSlide(next);
    };

    // Auto rotate
    startBannerTimer();
}

function goToSlide(index) {
    const slides = document.querySelectorAll('.slide-item');
    const contents = document.querySelectorAll('.slide-content');
    const dots = document.querySelectorAll('.indicator-dot');

    // Update CSS classes
    slides.forEach((el, i) => {
        if(i === index) {
            el.classList.remove('opacity-0', 'z-0');
            el.classList.add('opacity-100', 'z-10');
            // Animate content
            contents[i].classList.remove('translate-y-4', 'opacity-0');
            contents[i].classList.add('translate-y-0', 'opacity-100');
        } else {
            el.classList.remove('opacity-100', 'z-10');
            el.classList.add('opacity-0', 'z-0');
            // Reset content animation
            contents[i].classList.add('translate-y-4', 'opacity-0');
            contents[i].classList.remove('translate-y-0', 'opacity-100');
        }
    });

    dots.forEach((d, i) => {
        if(i === index) {
            d.classList.remove('w-2', 'bg-white/50');
            d.classList.add('w-8', 'bg-white');
        } else {
            d.classList.remove('w-8', 'bg-white');
            d.classList.add('w-2', 'bg-white/50');
        }
    });

    currentSlide = index;
    resetBannerTimer();
}

function startBannerTimer() {
    slideInterval = setInterval(() => {
        const next = (currentSlide + 1) % BANNER_SLIDES.length;
        goToSlide(next);
    }, 5000);
}

function resetBannerTimer() {
    clearInterval(slideInterval);
    startBannerTimer();
}

/* =========================================
   GRID & FILTER LOGIC
   ========================================= */
function bindToolbar() {
    // Desktop Inputs
    const searchInput = document.getElementById('search-input');
    const categoryFilter = document.getElementById('category-filter');
    const locationFilter = document.getElementById('location-filter'); // MỚI
    const sortSelect = document.getElementById('sort-select');
    
    // Price Range Inputs (MỚI)
    const priceMin = document.getElementById('price-min');
    const priceMax = document.getElementById('price-max');
    const priceBtn = document.getElementById('apply-price-btn');
    
    // Mobile Inputs
    const searchMobile = document.getElementById('search-input-mobile');
    const categoryMobile = document.getElementById('category-filter-mobile');
    const sortMobile = document.getElementById('sort-select-mobile');

    const prevBtn = document.getElementById('prev-page');
    const nextBtn = document.getElementById('next-page');

    // Handlers
    const handleSearch = debounce(e => {
        state.q = e.target.value.trim();
        state.page = 1;
        loadProducts();
    }, 400);

    const handleCategory = e => {
        state.category = e.target.value;
        state.page = 1;
        loadProducts();
    };

    // MỚI: Xử lý vị trí
    const handleLocation = e => {
        state.location = e.target.value;
        state.page = 1;
        loadProducts();
    };

    // MỚI: Xử lý nút áp dụng giá
    const handlePriceApply = () => {
        state.min_price = priceMin ? priceMin.value : '';
        state.max_price = priceMax ? priceMax.value : '';
        state.page = 1;
        loadProducts();
    };

    const handleSort = e => {
        const [by, dir] = e.target.value.split('|');
        state.order_by = by;
        state.order_dir = dir;
        state.page = 1;
        loadProducts();
    };

    // Bind Events
    if(searchInput) searchInput.addEventListener('input', handleSearch);
    if(searchMobile) searchMobile.addEventListener('input', handleSearch);
    initMarketSearchSuggest(searchInput);
    initMarketSearchSuggest(searchMobile);

    if(categoryFilter) categoryFilter.addEventListener('change', handleCategory);
    if(categoryMobile) categoryMobile.addEventListener('change', handleCategory);

    // Bind Location Filter (Lưu ý: Custom Dropdown sẽ trigger change event lên element gốc này)
    if(locationFilter) locationFilter.addEventListener('change', handleLocation);

    // Bind Price Button
    if(priceBtn) priceBtn.addEventListener('click', handlePriceApply);

    if(sortSelect) sortSelect.addEventListener('change', handleSort);
    if(sortMobile) sortMobile.addEventListener('change', handleSort);

    if(prevBtn) prevBtn.onclick = () => { 
        if(state.page > 1) { 
            state.page--; 
            loadProducts(); 
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } 
    };
    if(nextBtn) nextBtn.onclick = () => { 
        state.page++; 
        loadProducts(); 
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };
}

function bindQuickFilters() {
    // Chỉ trang admin mới có class admin-filters
    const pills = document.querySelectorAll('.admin-filters .filter-pill');
    pills.forEach(pill => {
        pill.addEventListener('click', () => {
            // Update UI
            pills.forEach(p => {
                p.classList.remove('is-active', 'bg-slate-50', 'text-slate-900', 'font-bold', 'border', 'border-slate-200', 'shadow-sm');
                p.classList.add('text-slate-600');
            });
            pill.classList.add('is-active', 'bg-slate-50', 'text-slate-900', 'font-bold', 'border', 'border-slate-200', 'shadow-sm');
            pill.classList.remove('text-slate-600');

            // Update Logic
            state.stockFilter = pill.dataset.filter || 'all';
            state.page = 1;
            loadProducts();
        });
    });
}

function hydrateMarketStateFromUrl() {
    const params = new URLSearchParams(window.location.search);
    const query = (params.get('q') || '').trim();
    const category = (params.get('category') || '').trim();
    const sort = (params.get('sort') || '').trim();

    if (query) state.q = query;
    if (category) state.category = category;
    if (sort === 'price_asc') {
        state.order_by = 'Price';
        state.order_dir = 'ASC';
    } else if (sort === 'price_desc') {
        state.order_by = 'Price';
        state.order_dir = 'DESC';
    } else if (sort === 'newest') {
        state.order_by = 'ProductID';
        state.order_dir = 'DESC';
    }

    const sortValue = `${state.order_by}|${state.order_dir}`;
    [
        ['search-input', state.q],
        ['search-input-mobile', state.q],
        ['sort-select', sortValue],
        ['sort-select-mobile', sortValue]
    ].forEach(([id, value]) => {
        const element = document.getElementById(id);
        if (element) element.value = value;
    });
}

function loadCategories() {
    fetch('/HeThongChamSocCaKoi/backend/api/shop/products/get_categories.php')
        .then(r => r.json())
        .then(cats => {
            // Sắp xếp: Đưa danh mục "Khác" xuống cuối cùng
            const sortedCats = cats.sort((a, b) => {
                if (a.CategoryName === 'Khác') return 1;
                if (b.CategoryName === 'Khác') return -1;
                return 0; // Giữ nguyên thứ tự mặc định của API
            });

            const els = [
                document.getElementById('category-filter'),
                document.getElementById('category-filter-mobile')
            ];
            const modalSel = document.getElementById('product-category');

            els.forEach(el => {
                if(el) {
                    el.innerHTML = '<option value="">Tất cả danh mục</option>' + 
                    sortedCats.map(c => `<option value="${c.CategoryID}">${c.CategoryName}</option>`).join('');
                    el.value = state.category;
                }
            });

            if(modalSel) {
                modalSel.innerHTML = '<option value="">Chọn loại...</option>' + 
                sortedCats.map(c => `<option value="${c.CategoryID}">${c.CategoryName}</option>`).join('');
            }
        })
        .catch(() => console.log('Không load được danh mục'));
}

function loadProducts() {
    const grid = document.getElementById('products-grid');
    const resultText = document.getElementById('toolbar-result');
    if (!grid) return;

    if(resultText) resultText.textContent = 'Đang tải dữ liệu...';
    
    // Loading skeleton (optional optimization)
    grid.style.opacity = '0.5';

    const params = new URLSearchParams({
        scope: window.role === 'Customer' ? 'public' : 'manage',
        page: state.page,
        per_page: state.per_page,
        q: state.q,
        category: state.category,
        order_by: state.order_by,
        order_dir: state.order_dir,
        // Gửi thêm params bộ lọc nâng cao
        // SỬA: Đổi tên tham số từ 'location' thành 'shop_address' để khớp với logic backend (thường map theo field ShopAddress)
        shop_address: state.location, 
        min_price: state.min_price,
        max_price: state.max_price
    });

    fetch('/HeThongChamSocCaKoi/backend/api/shop/products/list.php?' + params.toString())
        .then(r => r.json())
        .then(res => {
            const rawItems = res.items || [];
            
            // Logic lùi trang nếu trống
            if (!rawItems.length && state.page > 1) {
                state.page--;
                return loadProducts();
            }

            const items = applyStockFilter(rawItems);
            
            // Trang quản lý cần giữ nút sửa/xóa; trang khách dùng thẻ marketplace.
            const renderer = window.role === 'Customer'
                ? customerProductCardHTML
                : managementProductCardHTML;
            grid.innerHTML = items.map(p => renderer(p)).join('');
            grid.style.opacity = '1';

            // Re-init Icons
            if(window.lucide) window.lucide.createIcons();

            // Update Pagination Info
            const pageInfo = document.getElementById('page-info');
            if (pageInfo && res.total) {
                const totalPage = Math.max(1, Math.ceil(res.total / res.per_page));
                pageInfo.textContent = `Trang ${res.page} / ${totalPage}`;
            }

            // Update Stats Headers (Admin)
            updateStats(res);
            updateToolbarResult(res, items.length);
        })
        .catch(err => {
            grid.style.opacity = '1';
            toast('Lỗi tải dữ liệu', 'error');
            console.error(err);
        });
}

const marketSuggestCache = new Map();

function marketSuggestImage(url) {
    if (!url) return '/HeThongChamSocCaKoi/assets/images/default_product.png';
    return /^https?:\/\//i.test(url) ? url : '/' + String(url).replace(/^\/+/, '');
}

function marketSuggestDetailUrl(productId) {
    return `/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=${Number(productId || 0)}`;
}

function marketSuggestBoxFor(input) {
    const wrap = input ? input.closest('.market-search') : null;
    if (!wrap) return null;
    let box = wrap.querySelector('.market-search-suggest');
    if (!box) {
        box = document.createElement('div');
        box.className = 'market-search-suggest';
        box.hidden = true;
        wrap.appendChild(box);
    }
    return box;
}

function hideMarketSearchSuggest(input) {
    const box = marketSuggestBoxFor(input);
    if (!box) return;
    box.hidden = true;
    box.innerHTML = '';
}

function renderMarketSearchSuggest(input, query, items) {
    const box = marketSuggestBoxFor(input);
    if (!box) return;
    const q = String(query || '').trim();
    if (!q) {
        hideMarketSearchSuggest(input);
        return;
    }

    if (!Array.isArray(items) || items.length === 0) {
        box.innerHTML = `
            <div class="market-search-suggest-empty">Không có gợi ý phù hợp.</div>
        `;
        box.hidden = false;
        return;
    }

    box.innerHTML = `
        <div class="market-search-suggest-head">Gợi ý nhanh</div>
        ${items.map(item => `
            <a class="market-search-suggest-item" href="${marketSuggestDetailUrl(item.ProductID)}">
                <img src="${shopEscapeHtml(marketSuggestImage(item.ImageURL))}" alt="${shopEscapeHtml(item.Name)}" loading="lazy" decoding="async">
                <span>
                    <strong>${shopEscapeHtml(item.Name)}</strong>
                    <small>${shopEscapeHtml(item.CategoryName || 'Sản phẩm')} · ${shopEscapeHtml(item.ShopName || 'KoiCareS Shop')}</small>
                </span>
                <b>${formatPrice(item.Price || 0)}đ</b>
            </a>
        `).join('')}
    `;
    box.hidden = false;
}

async function fetchMarketSearchSuggest(query) {
    const q = String(query || '').trim();
    if (q.length < 2) return [];
    const key = [
        q.toLowerCase(),
        state.category || '',
        state.location || ''
    ].join('|');

    if (marketSuggestCache.has(key)) {
        return marketSuggestCache.get(key);
    }

    const params = new URLSearchParams({
        scope: window.role === 'Customer' ? 'public' : 'manage',
        page: '1',
        per_page: '6',
        q,
        category: state.category,
        shop_address: state.location,
        order_by: 'SoldCount',
        order_dir: 'DESC'
    });

    const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/products/list.php?' + params.toString());
    const data = await response.json();
    const items = Array.isArray(data.items) ? data.items : [];
    marketSuggestCache.set(key, items);
    return items;
}

function initMarketSearchSuggest(input) {
    if (!input || input.dataset.suggestBound === '1') return;
    input.dataset.suggestBound = '1';

    const updateSuggest = debounce(async () => {
        const query = input.value.trim();
        if (query.length < 2) {
            hideMarketSearchSuggest(input);
            return;
        }

        const box = marketSuggestBoxFor(input);
        if (box) {
            box.hidden = false;
            box.innerHTML = '<div class="market-search-suggest-empty">Đang tìm gợi ý...</div>';
        }

        try {
            const items = await fetchMarketSearchSuggest(query);
            if (input.value.trim() !== query) return;
            renderMarketSearchSuggest(input, query, items);
        } catch (error) {
            hideMarketSearchSuggest(input);
        }
    }, 220);

    input.addEventListener('input', updateSuggest);
    input.addEventListener('focus', updateSuggest);
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            hideMarketSearchSuggest(input);
            input.blur();
        }
    });

    document.addEventListener('click', event => {
        const wrap = input.closest('.market-search');
        if (wrap && !wrap.contains(event.target)) {
            hideMarketSearchSuggest(input);
        }
    });
}

function applyStockFilter(items) {
    if (!Array.isArray(items) || state.stockFilter === 'all') return items;
    if (state.stockFilter === 'low') {
        return items.filter(p => {
            const stock = Number(p.Stock ?? 0);
            return stock > 0 && stock <= LOW_STOCK_THRESHOLD;
        });
    }
    if (state.stockFilter === 'out') {
        return items.filter(p => Number(p.Stock ?? 0) <= 0);
    }
    return items;
}

function updateStats(res) {
    const totalSpan = document.getElementById('stat-total-products');
    const activeSpan = document.getElementById('stat-active-products');
    if(!totalSpan) return;

    const total = res.total || (res.items ? res.items.length : 0);
    totalSpan.textContent = total;
    
    // Tính active tạm thời
    const active = res.items ? res.items.filter(p => Number(p.Stock) > 0).length : 0;
    if(activeSpan) activeSpan.textContent = active;
}

function updateToolbarResult(res, count) {
    const el = document.getElementById('toolbar-result');
    if(!el) return;
    
    if(count === 0) {
        el.textContent = "Không tìm thấy sản phẩm nào.";
        return;
    }
    const total = res.total || count;
    const start = (state.page - 1) * state.per_page + 1;
    const end = start + count - 1;
    
    // Hiển thị thông tin lọc chi tiết hơn
    let filterInfo = '';
    if(state.location) filterInfo += ` • KV: ${state.location}`;
    if(state.min_price || state.max_price) filterInfo += ` • Giá: ${formatPrice(state.min_price || 0)} - ${state.max_price ? formatPrice(state.max_price) : '∞'}`;

    const personalized = res.personalization && res.personalization.active && res.personalization.has_wishlist_signal;
    const badge = personalized
        ? ' <span class="inline-flex items-center rounded-full bg-rose-50 text-rose-600 border border-rose-100 px-2 py-0.5 ml-2 text-xs">Gợi ý theo wishlist</span>'
        : '';

    el.innerHTML = `Hiển thị <strong class="text-slate-800">${start}-${end}</strong> / <strong>${total}</strong> kết quả${filterInfo}${badge}`;
}

/* =========================================
   CARD HTML GENERATOR (THE REACT PREVIEW LOOK)
   ========================================= */
function managementProductCardHTML(p) {
    const stock = Number(p.Stock ?? 0);
    const price = Number(p.Price || 0);
    const sold = Number(p.ActualSoldCount ?? p.SoldCount ?? 0);
    const isFav = Number(p.IsFavorite || 0) === 1;
    const rating = parseFloat(p.RatingAverage || 0).toFixed(1);
    const recReason = (p.RecommendationReason || '').trim();
    
    const imageUrl = p.ImageURL 
        ? (p.ImageURL.startsWith('/') ? p.ImageURL : '/' + p.ImageURL.replace(/^\/+/, '')) 
        : '/HeThongChamSocCaKoi/assets/images/default_product.png';

    const detailUrl = `/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=${p.ProductID}`;

    // Badge logic
    let badge = '';
    if(stock === 0) {
        badge = `<div class="absolute inset-0 bg-slate-900/60 backdrop-blur-[1px] flex items-center justify-center z-10">
                    <span class="bg-slate-800 text-white px-3 py-1 rounded-full text-xs font-bold border border-slate-600 shadow-xl">HẾT HÀNG</span>
                 </div>`;
    } else if (stock <= 5 && window.role === 'Admin') {
        badge = `<div class="absolute top-2 left-2 bg-amber-500 text-white px-2 py-0.5 rounded text-[10px] font-bold shadow-sm z-10">
                    SẮP HẾT (${stock})
                 </div>`;
    }

    // Buttons Logic
    let actionButtons = '';
    
    if (window.role === 'Admin' || window.role === 'Shop') {
        // Admin Actions
        // [FIX] Sử dụng hàm openDeleteModal thay vì thẻ <a>
        actionButtons = `
            <div class="flex justify-between items-center text-xs text-slate-500 font-medium bg-slate-50 p-2 rounded-lg border border-slate-100">
                <span>Mã SP: <span class="text-slate-800">#${p.ProductID}</span></span>
                <span>Kho: <span class="${stock < 5 ? 'text-rose-500 font-bold' : 'text-slate-800'}">${stock}</span></span>
            </div>
            <!-- Hidden Overlay for Admin Actions (Hover) -->
            <div class="absolute inset-0 bg-slate-900/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-2 backdrop-blur-[1px] z-20 top-0 h-[200px]">
                 <button onclick='event.stopPropagation(); openProductForm("edit", ${JSON.stringify(p).replace(/'/g, "&#39;")})' class="bg-white text-slate-800 w-10 h-10 rounded-full flex items-center justify-center hover:bg-sky-500 hover:text-white transition-colors shadow-lg" title="Sửa nhanh">
                    <i data-lucide="edit-3" class="w-4 h-4"></i>
                 </button>
                 <button onclick="event.stopPropagation(); confirmDeleteProduct(${p.ProductID})" class="bg-white text-rose-500 w-10 h-10 rounded-full flex items-center justify-center hover:bg-rose-500 hover:text-white transition-colors shadow-lg" title="Xóa">
                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                 </button>
            </div>
        `;
    } else {
        // Customer Actions
        const disabledClass = stock <= 0 ? 'bg-slate-100 text-slate-400 cursor-not-allowed shadow-none' : 'bg-slate-900 text-white hover:bg-slate-800 shadow-slate-900/20';
        const btnText = stock > 0 ? 'Thêm giỏ' : 'Hết hàng';
        
        actionButtons = `
            <div class="flex gap-2">
                <button 
                    onclick="event.stopPropagation(); addToCart(${p.ProductID}, 1, this.closest('.group').querySelector('img'))"
                    ${stock <= 0 ? 'disabled' : ''}
                    class="flex-1 flex items-center justify-center gap-2 py-2 rounded-xl text-sm font-bold shadow-lg transition-all active:scale-95 ${disabledClass}">
                    <i data-lucide="shopping-cart" class="w-4 h-4"></i> 
                    ${btnText}
                </button>
                <button onclick="event.stopPropagation(); checkUserInfoBeforeBuy(${p.ProductID}, ${price})" class="px-3 bg-sky-50 text-sky-600 border border-sky-100 rounded-xl hover:bg-sky-100 hover:scale-105 transition-all">
                    âš¡
                </button>
            </div>
        `;
    }

    // Wishlist Button (Customer only)
    let wishlistBtn = '';
    if(window.role === 'Customer') {
        wishlistBtn = `
        <button 
            onclick="event.stopPropagation(); toggleWishlist(${p.ProductID}, this)"
            class="absolute top-3 right-3 w-8 h-8 rounded-full flex items-center justify-center shadow-md transition-all z-20 ${isFav ? 'bg-rose-500 text-white' : 'bg-white text-slate-400 hover:text-rose-500'}">
            <i data-lucide="heart" class="w-4 h-4 ${isFav ? 'fill-current' : ''}"></i>
        </button>`;
    }

    // Render Full Card
    return `
    <div onclick="window.location.href='${detailUrl}'" class="group bg-white rounded-2xl border border-slate-100 shadow-sm hover:shadow-xl hover:shadow-sky-900/5 transition-all duration-300 relative flex flex-col overflow-hidden hover:-translate-y-1 cursor-pointer">
        <!-- Image Area -->
        <div class="relative aspect-[4/3] bg-sky-50 overflow-hidden">
            <img src="${imageUrl}" alt="${shopEscapeHtml(p.Name)}" class="w-full h-full object-cover mix-blend-multiply group-hover:scale-110 transition-transform duration-500" loading="lazy" decoding="async">
            ${badge}
            ${wishlistBtn}
            ${window.role === 'Admin' ? '' : '' /* Admin actions are handled in badge logic above to be overlay */}
        </div>

        <!-- Body -->
        <div class="p-4 flex flex-col flex-1">
            <div class="mb-2 flex items-center gap-2">
                <span class="text-[10px] font-bold uppercase tracking-wider text-sky-600 bg-sky-50 px-2 py-0.5 rounded border border-sky-100">
                    ${shopEscapeHtml(p.CategoryName || 'Sản phẩm')}
                </span>
                ${recReason ? `<span class="text-[10px] font-bold text-rose-600 bg-rose-50 px-2 py-0.5 rounded border border-rose-100">${shopEscapeHtml(recReason)}</span>` : ''}
                <div class="flex items-center gap-1 text-amber-400 text-xs ml-auto">
                    <i data-lucide="star" class="w-3 h-3 fill-current"></i>
                    <span class="text-slate-400 font-medium">${rating}</span>
                </div>
            </div>

            <h3 class="text-base font-bold text-slate-800 mb-1 line-clamp-2 min-h-[3rem] group-hover:text-sky-600 transition-colors">
                <span title="${shopEscapeHtml(p.Name)}">${shopEscapeHtml(p.Name)}</span>
            </h3>

            <div class="flex items-center gap-1 mb-3 text-xs text-slate-500">
                <i data-lucide="map-pin" class="w-3 h-3 text-slate-400"></i>
                <span>${shopEscapeHtml(p.ShopAddress || 'Kho trung tâm')}</span>
            </div>

            <div class="mt-auto pt-3 border-t border-slate-50">
                <div class="flex justify-between items-center mb-3">
                    <span class="text-lg font-extrabold text-rose-600">
                        ${formatPrice(price)} đ
                    </span>
                    <span class="text-xs text-slate-400 font-medium">
                        Đã bán ${sold}
                    </span>
                </div>
                ${actionButtons}
            </div>
        </div>
    </div>
    `;
}

/* =========================================
   MODAL & FORM LOGIC (ADMIN)
   ========================================= */
function initProductFormUI() {
    const form = document.getElementById('product-form');
    if(!form) return;

    const imgInput = form.querySelector('input[name="ImageFile"]');
    const imgPreview = document.getElementById('primary-image-preview');
    const mediaInput = form.querySelector('input[name="MediaFiles[]"]');
    
    // TỰ ĐỘNG FORMAT GIÁ
    const priceInput = form.querySelector('input[name="Price"]');
    if(priceInput) {
        priceInput.addEventListener('input', function(e) {
            // Xóa hết ký tự không phải số
            let val = e.target.value.replace(/\D/g, '');
            // Format lại có dấu chấm
            if(val) {
                val = parseInt(val, 10).toLocaleString('vi-VN').replace(/\./g, '.');
            }
            e.target.value = val;
        });
        
        // Đổi type sang text để hiển thị được dấu chấm (mặc định type=number không cho phép)
        priceInput.setAttribute('type', 'text');
    }

    if(imgInput && imgPreview) {
        imgInput.addEventListener('change', () => {
            const file = imgInput.files[0];
            if(file) {
                const reader = new FileReader();
                reader.onload = e => imgPreview.src = e.target.result;
                reader.readAsDataURL(file);
            }
        });
    }

    if(mediaInput) {
        mediaInput.addEventListener('change', handleMediaFilesChange);
    }

    form.onsubmit = submitProductForm;
}

function openProductForm(mode, product = {}) {
    const modal = document.getElementById('product-form-modal');
    const title = document.getElementById('product-form-title');
    const btn = document.getElementById('product-form-submit');
    const form = document.getElementById('product-form');
    
    if(!modal) return;
    
    // Show modal (flex)
    modal.style.display = 'flex';
    
    // Reset data
    form.reset();
    productFormState = {
        mode: mode,
        productId: product.ProductID || null,
        newMediaFiles: [],
        mediaToDelete: []
    };
    
    // UI Text
    title.innerHTML = mode === 'add' ? 'Thêm sản phẩm mới' : 'Chỉnh sửa sản phẩm';
    btn.innerHTML = mode === 'add' 
        ? '<i data-lucide="plus" class="w-4 h-4"></i> <span>Thêm mới</span>' 
        : '<i data-lucide="check-circle" class="w-4 h-4"></i> <span>Cập nhật</span>';

    // Populate Data
    if(mode === 'edit') {
        form.elements['ProductID'].value = product.ProductID;
        form.elements['Name'].value = product.Name;
        
        // Format giá khi mở form edit (VD: 1000000 -> 1.000.000)
        form.elements['Price'].value = product.Price 
            ? parseInt(product.Price).toLocaleString('vi-VN') 
            : '';

        form.elements['Stock'].value = product.Stock;
        form.elements['Description'].value = product.Description;
        form.elements['CategoryID'].value = product.CategoryID;
        form.elements['CurrentImageURL'].value = product.ImageURL;
        
        const imgPreview = document.getElementById('primary-image-preview');
        imgPreview.src = product.ImageURL ? (product.ImageURL.startsWith('/') ? product.ImageURL : '/'+product.ImageURL) : '/HeThongChamSocCaKoi/assets/images/default_product.png';
        
        // Load media
        loadProductMedia(product.ProductID);
        loadProductVariants(product.ProductID);
    } else {
        document.getElementById('product-media-list').innerHTML = '';
        document.getElementById('primary-image-preview').src = '/HeThongChamSocCaKoi/assets/images/default_product.png';
        renderVariantRows([]);
    }

    if(window.lucide) window.lucide.createIcons();
}

function closeProductForm() {
    document.getElementById('product-form-modal').style.display = 'none';
}

// Logic upload media (giữ nguyên logic, đổi HTML)
function handleMediaFilesChange(e) {
    const files = Array.from(e.target.files || []);
    const listEl = document.getElementById('product-media-list');
    
    files.forEach(file => {
        const tempId = Date.now() + Math.random();
        const type = file.type.startsWith('video') ? 'video' : 'image';
        productFormState.newMediaFiles.push({ id: tempId, file, type });

        const url = URL.createObjectURL(file);
        
        const item = document.createElement('div');
        item.className = "w-16 h-16 shrink-0 rounded-lg bg-slate-100 overflow-hidden relative group border border-slate-200";
        item.innerHTML = `
            ${type === 'video' ? `<video src="${url}" class="w-full h-full object-cover" preload="metadata" muted playsinline></video>` : `<img src="${url}" class="w-full h-full object-cover" loading="lazy" decoding="async">`}
            <button type="button" class="absolute top-0.5 right-0.5 bg-rose-500 text-white rounded p-0.5 opacity-0 group-hover:opacity-100 transition-opacity" onclick="this.parentElement.remove()">
                <i data-lucide="x" class="w-3 h-3"></i>
            </button>
        `;
        listEl.appendChild(item);
    });
    
    if(window.lucide) window.lucide.createIcons();
    e.target.value = '';
}

function loadProductMedia(pid) {
    const listEl = document.getElementById('product-media-list');
    listEl.innerHTML = '<div class="media-loading-spinner relative left-4 top-2"></div>';

    fetch(`/HeThongChamSocCaKoi/backend/api/shop/products/get_media.php?product_id=${pid}`)
        .then(r => r.json())
        .then(res => {
            listEl.innerHTML = '';
            (res.items || []).forEach(m => {
                const item = document.createElement('div');
                item.className = "w-16 h-16 shrink-0 rounded-lg bg-slate-100 overflow-hidden relative group border border-slate-200";
                const url = m.ImageURL.startsWith('/') ? m.ImageURL : '/'+m.ImageURL;
                
                item.innerHTML = `
                    ${m.MediaType === 'video' ? `<video src="${url}" class="w-full h-full object-cover" preload="metadata" muted playsinline></video>` : `<img src="${url}" class="w-full h-full object-cover" loading="lazy" decoding="async">`}
                    <button type="button" class="absolute top-0.5 right-0.5 bg-rose-500 text-white rounded p-0.5 opacity-0 group-hover:opacity-100 transition-opacity" 
                        onclick="removeExistingMedia(${m.ProductImageID}, this.parentElement)">
                        <i data-lucide="x" class="w-3 h-3"></i>
                    </button>
                `;
                listEl.appendChild(item);
            });
            if(window.lucide) window.lucide.createIcons();
        });
}

function removeExistingMedia(id, el) {
    productFormState.mediaToDelete.push(id);
    el.remove();
}

function renderVariantRows(variants = []) {
    const listEl = document.getElementById('product-variant-list');
    if (!listEl) return;

    listEl.innerHTML = '';
    if (!Array.isArray(variants) || variants.length === 0) {
        listEl.innerHTML = `
            <div class="variant-empty rounded-xl border border-dashed border-slate-200 bg-white p-4 text-center text-xs text-slate-500">
                Chưa có phân loại riêng. Hệ thống sẽ dùng giá và tồn kho chính của sản phẩm.
            </div>
        `;
        syncVariantsJson();
        return;
    }

    variants.forEach(variant => addVariantRow(variant, false));
    syncVariantsJson();
}

function addVariantRow(variant = {}, shouldSync = true) {
    const listEl = document.getElementById('product-variant-list');
    if (!listEl) return;

    const emptyEl = listEl.querySelector('.variant-empty');
    if (emptyEl) emptyEl.remove();

    const row = document.createElement('div');
    row.className = 'variant-row grid grid-cols-1 md:grid-cols-12 gap-2 bg-white border border-slate-200 rounded-xl p-3';
    row.innerHTML = `
        <input type="hidden" data-field="VariantID" value="${Number(variant.VariantID || 0)}">
        <div class="md:col-span-3">
            <label class="block text-[11px] font-bold text-slate-400 uppercase mb-1">Tên phân loại</label>
            <input type="text" data-field="VariantName" value="${shopEscapeHtml(variant.VariantName || '')}" class="w-full px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-sm" placeholder="VD: 5kg / size M">
        </div>
        <div class="md:col-span-2">
            <label class="block text-[11px] font-bold text-slate-400 uppercase mb-1">SKU</label>
            <input type="text" data-field="SKU" value="${shopEscapeHtml(variant.SKU || '')}" class="w-full px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-sm" placeholder="SKU">
        </div>
        <div class="md:col-span-2">
            <label class="block text-[11px] font-bold text-slate-400 uppercase mb-1">Giá</label>
            <input type="text" data-field="Price" value="${variant.Price ? Number(variant.Price).toLocaleString('vi-VN') : ''}" class="w-full px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-sm" placeholder="0">
        </div>
        <div class="md:col-span-1">
            <label class="block text-[11px] font-bold text-slate-400 uppercase mb-1">Kho</label>
            <input type="number" min="0" data-field="Stock" value="${variant.Stock ?? ''}" class="w-full px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-sm" placeholder="0">
        </div>
        <div class="md:col-span-2">
            <label class="block text-[11px] font-bold text-slate-400 uppercase mb-1">Thuộc tính</label>
            <input type="text" data-field="AttributesText" value="${shopEscapeHtml(variant.AttributesText || variant.Attributes || '')}" class="w-full px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-sm" placeholder="VD: hạt nổi">
        </div>
        <div class="md:col-span-1 flex md:block items-center gap-2 pt-5">
            <label class="inline-flex items-center gap-1 text-xs text-slate-600">
                <input type="checkbox" data-field="IsDefault" ${Number(variant.IsDefault || 0) === 1 ? 'checked' : ''}>
                Mặc định
            </label>
        </div>
        <div class="md:col-span-1 flex items-end justify-end">
            <button type="button" onclick="removeVariantRow(this)" class="w-9 h-9 rounded-lg bg-rose-50 text-rose-500 hover:bg-rose-100" title="Xóa phân loại">×</button>
        </div>
    `;

    listEl.appendChild(row);

    row.querySelectorAll('input').forEach(input => {
        input.addEventListener('input', syncVariantsJson);
        input.addEventListener('change', () => {
            if (input.dataset.field === 'IsDefault' && input.checked) {
                listEl.querySelectorAll('[data-field="IsDefault"]').forEach(cb => {
                    if (cb !== input) cb.checked = false;
                });
            }
            syncVariantsJson();
        });
    });

    if (shouldSync) syncVariantsJson();
}

function removeVariantRow(button) {
    const row = button.closest('.variant-row');
    if (row) row.remove();

    const listEl = document.getElementById('product-variant-list');
    if (listEl && !listEl.querySelector('.variant-row')) {
        renderVariantRows([]);
        return;
    }
    syncVariantsJson();
}

function variantNumber(value) {
    const raw = String(value ?? '').replace(/\./g, '').replace(/,/g, '').trim();
    const n = Number(raw);
    return Number.isFinite(n) ? n : 0;
}

function collectVariantRows() {
    const listEl = document.getElementById('product-variant-list');
    if (!listEl) return [];

    const rows = Array.from(listEl.querySelectorAll('.variant-row')).map(row => {
        const get = field => row.querySelector(`[data-field="${field}"]`);
        const variantName = (get('VariantName')?.value || '').trim();
        const sku = (get('SKU')?.value || '').trim();
        const attributesText = (get('AttributesText')?.value || '').trim();
        const price = variantNumber(get('Price')?.value);
        const stock = Math.max(0, parseInt(get('Stock')?.value || '0', 10) || 0);

        return {
            VariantID: Number(get('VariantID')?.value || 0),
            VariantName: variantName,
            SKU: sku,
            Price: price,
            Stock: stock,
            AttributesText: attributesText,
            IsDefault: get('IsDefault')?.checked ? 1 : 0,
            Status: 'active'
        };
    }).filter(v => v.VariantName || v.SKU || v.Price > 0 || v.Stock > 0 || v.AttributesText);

    if (rows.length > 0 && !rows.some(v => Number(v.IsDefault) === 1)) {
        rows[0].IsDefault = 1;
    }

    return rows;
}

function syncVariantsJson() {
    const hidden = document.getElementById('product-variants-json');
    if (!hidden) return;
    hidden.value = JSON.stringify(collectVariantRows());
}

function loadProductVariants(pid) {
    renderVariantRows([]);
    fetch(`/HeThongChamSocCaKoi/backend/api/shop/products/get_one.php?id=${pid}`)
        .then(r => r.json())
        .then(product => {
            if (product && Array.isArray(product.Variants)) {
                renderVariantRows(product.Variants);
            }
        })
        .catch(() => renderVariantRows([]));
}

function submitProductForm(e) {
    e.preventDefault();
    const form = e.target;
    const url = productFormState.mode === 'add' 
        ? '/HeThongChamSocCaKoi/backend/api/shop/products/add.php'
        : '/HeThongChamSocCaKoi/backend/api/shop/products/edit.php';
    
    syncVariantsJson();
    const fd = new FormData(form);
    
    // QUAN TRỌNG: Loại bỏ dấu chấm trong giá trước khi gửi lên server
    const rawPrice = fd.get('Price').toString().replace(/\./g, '');
    fd.set('Price', rawPrice);

    // Append extra files
    productFormState.newMediaFiles.forEach(f => fd.append('MediaFiles[]', f.file));
    if(productFormState.mediaToDelete.length) {
        fd.append('DeletedMediaIds', productFormState.mediaToDelete.join(','));
    }

    fetch(url, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if(res.success) {
                toast('Lưu thành công', 'success');
                closeProductForm();
                loadProducts();
            } else {
                toast(res.error || 'Lỗi', 'error');
            }
        })
        .catch(() => toast('Lỗi kết nối', 'error'));
}

/* =========================================
   DELETE MODAL LOGIC (MỚI)
   ========================================= */
function confirmDeleteProduct(id) {
    deleteProductId = id;
    const modal = document.getElementById('delete-confirm-modal');
    if (modal) {
        modal.style.display = 'flex';
        // Reset animation nếu cần
        const content = modal.querySelector('.modal-content');
        if (content) {
            content.classList.remove('animate-zoom-in');
            void content.offsetWidth; // trigger reflow
            content.classList.add('animate-zoom-in');
        }
    }
}

function closeDeleteModal() {
    deleteProductId = null;
    const modal = document.getElementById('delete-confirm-modal');
    if (modal) {
        modal.style.display = 'none';
    }
}

function performDeleteProduct() {
    if (!deleteProductId) return;

    const csrfToken = window.KoiCareSGetCommerceCsrf
        ? window.KoiCareSGetCommerceCsrf()
        : (window.KoiCareSCommerceCsrf || '');

    fetch('/HeThongChamSocCaKoi/backend/api/shop/products/delete.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
        },
        body: JSON.stringify({ ProductID: deleteProductId })
    })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(data.error || 'Xoa san pham that bai');
            }
            return data;
        })
        .then(data => {
            if (data.success) {
                toast('Da xoa san pham', 'success');
                loadProducts();
            } else {
                toast(data.error || 'Xoa that bai', 'error');
            }
        })
        .catch(err => toast(err.message || 'Xoa that bai', 'error'))
        .finally(() => {
            closeDeleteModal();
        });
}
/* =========================================
   CART ACTIONS & ANIMATION
   ========================================= */
function addToCart(pid, qty = 1, imgEl = null, variantId = null) {
    const animateToCart = () => {
        if (!imgEl) return;

        const cartTarget =
            document.getElementById('cart-btn') ||
            document.querySelector('a[href*="/cart.php"]') ||
            document.getElementById('cart-badge');

        if (!cartTarget) return;

        const rect = imgEl.getBoundingClientRect();
        const cartRect = cartTarget.getBoundingClientRect();
        if (!rect.width || !rect.height || !cartRect.width || !cartRect.height) return;

        const clone = imgEl.cloneNode(true);
        clone.style.position = 'fixed';
        clone.style.zIndex = '9999';
        clone.style.left = rect.left + 'px';
        clone.style.top = rect.top + 'px';
        clone.style.width = rect.width + 'px';
        clone.style.height = rect.height + 'px';
        clone.style.borderRadius = '12px';
        clone.style.objectFit = 'cover';
        clone.style.transition = 'all 1.2s cubic-bezier(0.19, 1, 0.22, 1)'; 
        clone.style.pointerEvents = 'none';
        document.body.appendChild(clone);

        const targetLeft = cartRect.left + (cartRect.width / 2) - 15;
        const targetTop = cartRect.top + (cartRect.height / 2) - 15;

        requestAnimationFrame(() => {
            clone.style.left = targetLeft + 'px';
            clone.style.top = targetTop + 'px';
            clone.style.width = '30px';
            clone.style.height = '30px';
            clone.style.opacity = '0.7';
            clone.style.borderRadius = '50%';
        });
        setTimeout(() => clone.remove(), 1200);
    };

    fetch("/HeThongChamSocCaKoi/backend/api/shop/add_to_cart.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ ProductID: pid, Quantity: qty, VariantID: variantId })
    })
    .then(r => r.json())
    .then(res => {
        if(res.success) {
            toast(`Đã thêm vào giỏ hàng!`, 'success');
            animateToCart();
            const badge = document.getElementById('cart-badge');
            if(badge && res.distinct_count !== undefined) {
                badge.innerText = res.distinct_count;
                badge.style.display = Number(res.distinct_count) > 0 ? 'flex' : 'none';
            }
        } else {
            toast(res.error, 'error');
        }
    })
    .catch(() => toast('Lỗi kết nối', 'error'));
}

async function checkUserInfoBeforeBuy(pid, price = null, qty = 1, variantId = null) {
  // Logic mua ngay... (giữ nguyên)
  try {
    toast("🔁 Đang chuẩn bị đơn hàng...");
    let unitPrice = Number(price);
    if (!unitPrice || isNaN(unitPrice) || unitPrice <= 0) {
      const r = await fetch(`/HeThongChamSocCaKoi/backend/api/shop/products/get_one.php?id=${pid}`);
      const p = await r.json();
      if (p.error || !p.Price) {
        toast("Không lấy được thông tin sản phẩm", "error");
        return;
      }
      unitPrice = Number(p.Price);
    }
    const total = unitPrice * qty;
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/shop/create_order.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        ProductID: pid,
        VariantID: variantId,
        Quantity: qty,
        TotalAmount: total,
        PaymentMethod: "vietqr" 
      })
    });
    const data = await res.json();
    if (!data.success) {
      toast(data.error || "Lỗi tạo đơn hàng", "error");
      return;
    }
    window.location.href = `/HeThongChamSocCaKoi/frontend/customer/shopping/checkout.php?order=${data.order_id}`;
  } catch (err) {
    console.error(err);
    toast("❌ Lỗi khi tạo đơn hàng", "error");
  }
}

function toggleWishlist(pid, btn) {
    const icon = btn.querySelector('svg, i');
    const setButtonState = (favorited) => {
        btn.classList.toggle('active', favorited);
        btn.classList.toggle('is-active', favorited);
        btn.classList.toggle('bg-rose-500', favorited);
        btn.classList.toggle('text-white', favorited);
        btn.classList.toggle('bg-white', !favorited);
        btn.classList.toggle('text-slate-400', !favorited);
        btn.setAttribute('aria-label', favorited ? 'Bỏ khỏi yêu thích' : 'Thêm vào yêu thích');
        if (icon && icon.tagName.toLowerCase() === 'svg') {
            icon.setAttribute('fill', favorited ? 'currentColor' : 'none');
        }
    };

    btn.disabled = true;
    fetch('/HeThongChamSocCaKoi/backend/api/shop/wishlist/toggle.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ ProductID: pid })
    })
    .then(r => r.json())
    .then(res => {
        if(res.success) {
            setButtonState(!!res.favorited);
            const count = Number(res.favorite_count || 0);
            document.querySelectorAll(`[data-favorite-count-for="${pid}"]`).forEach((el) => {
                const strong = el.querySelector('strong');
                if (strong) strong.textContent = count.toLocaleString('vi-VN');
                const label = el.querySelector('[data-favorite-label]');
                if (label) label.textContent = `${count.toLocaleString('vi-VN')} lượt yêu thích`;
            });
            toast(
                res.favorited ? 'Đã thêm vào yêu thích' : 'Đã bỏ khỏi yêu thích',
                'success',
                `${count.toLocaleString('vi-VN')} lượt yêu thích cho sản phẩm này.`
            );
        } else {
            toast(res.error || 'Không thể cập nhật yêu thích', 'error');
        }
    })
    .catch(() => toast('Không thể cập nhật yêu thích lúc này', 'error'))
    .finally(() => { btn.disabled = false; });
}

/* =========================================
   NEW: ORDER MANAGEMENT LOGIC (Hủy đơn, Ship)
   ========================================= */

// Modal Hủy Đơn
let cancelOrderId = 0;
function confirmCancel(id, isPaid) {
    cancelOrderId = id;
    const modal = document.getElementById('cancelModal');
    const warning = document.getElementById('cancelWarning');
    if (!modal) return;

    if (isPaid) {
        warning.innerText = "⚠️ Đơn này ĐÃ THANH TOÁN. Hệ thống sẽ tự động hoàn tiền ví cho khách.";
        warning.style.color = "#b91c1c";
    } else {
        warning.innerText = "Đơn chưa thanh toán. Hủy sẽ đóng giao dịch.";
        warning.style.color = "#64748b";
    }
    modal.style.display = 'block';
}

function shopProductsConfirm(message, confirmText = 'Xác nhận', danger = false) {
    return new Promise((resolve) => {
        const old = document.getElementById('shop-products-confirm-modal');
        if (old) old.remove();
        const modal = document.createElement('div');
        modal.id = 'shop-products-confirm-modal';
        modal.style.cssText = 'position:fixed;inset:0;z-index:3000;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.55);padding:18px;';
        modal.innerHTML = `
            <div style="width:min(420px,100%);border-radius:18px;background:#fff;box-shadow:0 24px 70px rgba(15,23,42,.24);overflow:hidden">
                <div style="padding:20px;border-bottom:1px solid #e2e8f0">
                    <strong style="display:block;color:#0f172a;font-size:20px">Xác nhận thao tác</strong>
                    <p style="margin:8px 0 0;color:#475569;font-weight:700;line-height:1.5">${escapeHtml(message)}</p>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;padding:16px">
                    <button type="button" data-confirm-ok style="min-height:44px;border:0;border-radius:12px;background:${danger ? '#e11d48' : '#087782'};color:#fff;font-weight:900">${escapeHtml(confirmText)}</button>
                    <button type="button" data-confirm-cancel style="min-height:44px;border:1px solid #cbd5e1;border-radius:12px;background:#fff;color:#475569;font-weight:900">Hủy</button>
                </div>
            </div>
        `;
        document.body.appendChild(modal);
        const done = (value) => {
            modal.remove();
            resolve(value);
        };
        modal.addEventListener('click', (event) => {
            if (event.target === modal || event.target.closest('[data-confirm-cancel]')) done(false);
            if (event.target.closest('[data-confirm-ok]')) done(true);
        });
    });
}

async function submitShopCancel() {
    const reason = document.getElementById('cancelReason').value.trim();
    if (!reason) { toast("Vui lòng nhập lý do.", 'error'); return; }
    if (!await shopProductsConfirm("Bạn chắc chắn muốn hủy đơn này?", "Hủy đơn", true)) return;

    fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/shop_cancel.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: cancelOrderId, reason: reason })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            toast("Đã hủy đơn.", 'success');
            location.reload();
        } else {
            toast(res.error || 'Không thể hủy đơn.', 'error');
        }
    })
    .catch(() => toast("Lỗi kết nối", 'error'));
}

// Modal Giao Hàng (Ship)
function openShipModal(orderId) {
    const el = document.getElementById('shipOrderId');
    const modal = document.getElementById('shipModal');
    if (el && modal) {
        el.value = orderId;
        modal.style.display = 'block';
    }
}

// Modal Khiếu Nại (Dispute)
let currentDisputeOrder = null;
function openResolveModal(orderData) {
    currentDisputeOrder = orderData; // orderData là object JSON từ PHP
    const modal = document.getElementById('resolveModal');
    if (!modal) return;
    
    document.getElementById('disputeReasonText').innerText = orderData.DisputeReason;
    // ... Logic hiển thị ảnh bằng chứng (giữ nguyên logic trong file PHP cũ của bạn, chuyển vào đây nếu muốn tách JS)
    modal.style.display = 'block';
}

async function submitResolve(action) {
    const reply = document.getElementById('disputeReply').value;
    if (!currentDisputeOrder) return;
    if (!await shopProductsConfirm(action === 'refund' ? 'Xác nhận hoàn tiền khiếu nại này?' : 'Chuyển khiếu nại này cho Admin xử lý?', action === 'refund' ? 'Hoàn tiền' : 'Chuyển Admin', action === 'refund')) return;
    
    fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/resolve_dispute.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: currentDisputeOrder.OrderID, action: action, reply: reply })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            toast(res.message || 'Đã xử lý khiếu nại.', 'success');
            location.reload();
        } else {
            toast(res.error || 'Không thể xử lý khiếu nại.', 'error');
        }
    });
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
}

// Helpers
function debounce(fn, ms) { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; }
function formatPrice(p) { return Number(p).toLocaleString('vi-VN'); }
function shopEscapeHtml(s) { return (s||'').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m]); }

/* ==========================================================================
   CUSTOMER COMMERCE UI
   Các hàm dưới đây thay thế phần render cũ trên trang khách hàng.
   ========================================================================== */
const MARKET_BANNER_SLIDES = [
    {
        image: '/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_bundle_commerce.jpg',
        tag: 'Bộ sưu tập nổi bật',
        title: 'Combo chăm hồ trọn bộ\ncho người nuôi Koi',
        desc: 'Từ thức ăn, lọc nước đến dụng cụ vệ sinh, mọi nhóm sản phẩm chính đều được gom trong một nơi.',
        alt: 'Bộ sản phẩm thức ăn, lọc nước và dụng cụ chăm hồ Koi',
        focus: '74% center'
    },
    {
        image: '/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_food_commerce.jpg',
        tag: 'Thức ăn Koi',
        title: 'Chọn đúng thức ăn,\ngiữ màu sắc và thể trạng ổn định',
        desc: 'Các dòng cám tăng màu, tăng trưởng và duy trì sức khỏe được đặt cạnh nhau để dễ so sánh.',
        alt: 'Các sản phẩm thức ăn cho cá Koi trên nền hồ cá',
        focus: '74% center'
    },
    {
        image: '/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_filter_commerce.jpg',
        tag: 'Hồ trong, cá khỏe',
        title: 'Thiết bị lọc và xử lý nước\ncho hồ vận hành ổn định',
        desc: 'Bộ lọc, máy lọc và bơm nước được chọn để giúp bạn kiểm soát dòng chảy và chất lượng nước.',
        alt: 'Thiết bị lọc nước, máy lọc và bơm cho hồ cá Koi',
        focus: '74% center'
    },
    {
        image: '/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_maintenance_commerce.jpg',
        tag: 'Bảo trì hồ',
        title: 'Dọn rêu, vệ sinh kính,\ngiữ hồ sạch mỗi ngày',
        desc: 'Các dụng cụ cạo rêu, vợt cá, chổi vệ sinh và phụ kiện bảo trì được đặt đúng nhóm nhu cầu.',
        alt: 'Dụng cụ vệ sinh, vợt cá và phụ kiện bảo trì hồ cá',
        focus: '74% center'
    },
    {
        image: '/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_watercare_commerce.jpg',
        tag: 'Xử lý nước',
        title: 'Vi sinh và hóa chất\ncho nước hồ trong ổn định',
        desc: 'Nhóm sản phẩm xử lý pH, khử mùi, làm trong nước và hỗ trợ hệ vi sinh được tách rõ để dễ chọn.',
        alt: 'Các sản phẩm vi sinh và hóa chất xử lý nước hồ cá',
        focus: '74% center'
    },
    {
        image: '/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_tracking_commerce.jpg',
        tag: 'Mua sắm minh bạch',
        title: 'Đặt hàng, chat shop,\ntheo dõi từng trạng thái',
        desc: 'Luồng mua sắm có thông tin shop, hội thoại, tracking và bảo vệ đơn hàng trong cùng hệ thống.',
        alt: 'Minh họa đơn hàng, chat với shop và theo dõi vận chuyển',
        focus: '72% center'
    }
];

function renderLocationOptions() {
    const select = document.getElementById('location-filter');
    if (!select) return;

    select.innerHTML = '<option value="">Toàn quốc</option>'
        + VIETNAM_LOCATIONS.map(location => (
            `<option value="${shopEscapeHtml(location)}">${shopEscapeHtml(location)}</option>`
        )).join('');
}

function toast(message, type = 'success', detail = '') {
    const stack = document.getElementById('toast-stack');
    if (!stack) return;

    const icon = type === 'success'
        ? 'check-circle'
        : type === 'error'
            ? 'x-circle'
            : 'alert-triangle';
    const item = document.createElement('div');
    item.className = `commerce-toast ${type}`;
    item.innerHTML = `
        <i data-lucide="${icon}"></i>
        <span class="commerce-toast-copy">
            <strong>${shopEscapeHtml(message)}</strong>
            ${detail ? `<small>${shopEscapeHtml(detail)}</small>` : ''}
        </span>
        <button type="button" aria-label="Đóng thông báo"><i data-lucide="x"></i></button>
    `;
    item.querySelector('button').addEventListener('click', () => item.remove());
    stack.appendChild(item);
    if (window.lucide) window.lucide.createIcons();

    window.setTimeout(() => item.remove(), 3600);
}

function initBannerCarousel() {
    const container = document.getElementById('banner-slides-container');
    const indicators = document.getElementById('banner-indicators');
    if (!container || !indicators) return;

    container.innerHTML = MARKET_BANNER_SLIDES.map((slide, index) => `
        <article class="market-slide ${index === 0 ? 'active' : ''}" data-index="${index}">
            <img src="${slide.image}"
                alt="${shopEscapeHtml(slide.alt || slide.title.replace(/\n/g, ' '))}"
                loading="${index === 0 ? 'eager' : 'lazy'}"
                decoding="async"
                fetchpriority="${index === 0 ? 'high' : 'auto'}"
                style="object-position: ${slide.focus || 'center center'};">
            <div class="market-slide-overlay">
                <div class="market-slide-content">
                    <span class="market-slide-tag">${slide.tag}</span>
                    <h2>${slide.title}</h2>
                    <p>${slide.desc}</p>
                </div>
            </div>
        </article>
    `).join('');

    indicators.innerHTML = MARKET_BANNER_SLIDES.map((_, index) => `
        <button type="button"
            class="market-indicator ${index === 0 ? 'active' : ''}"
            aria-label="Xem banner ${index + 1}"
            onclick="goToSlide(${index})"></button>
    `).join('');

    const previous = document.getElementById('banner-prev');
    const next = document.getElementById('banner-next');
    if (previous) {
        previous.onclick = () => goToSlide((currentSlide - 1 + MARKET_BANNER_SLIDES.length) % MARKET_BANNER_SLIDES.length);
    }
    if (next) {
        next.onclick = () => goToSlide((currentSlide + 1) % MARKET_BANNER_SLIDES.length);
    }

    startBannerTimer();
}

function goToSlide(index) {
    document.querySelectorAll('.market-slide').forEach((slide, slideIndex) => {
        slide.classList.toggle('active', slideIndex === index);
    });
    document.querySelectorAll('.market-indicator').forEach((indicator, indicatorIndex) => {
        indicator.classList.toggle('active', indicatorIndex === index);
    });

    currentSlide = index;
    resetBannerTimer();
}

function startBannerTimer() {
    window.clearInterval(slideInterval);
    slideInterval = window.setInterval(() => {
        goToSlide((currentSlide + 1) % MARKET_BANNER_SLIDES.length);
    }, 6500);
}

function customerProductCardHTML(product) {
    const stock = Number(product.Stock || 0);
    const price = Number(product.Price || 0);
    const sold = Number(product.ActualSoldCount ?? product.SoldCount ?? 0);
    const isFavorite = Number(product.IsFavorite || 0) === 1;
    const rating = Number(product.RatingAverage || 0).toFixed(1);
    const recommendation = String(product.RecommendationReason || '').trim();
    const shopName = String(product.ShopName || 'KoiCareS Shop');
    const shopInitial = shopName.trim().charAt(0).toUpperCase() || 'K';
    const imageUrl = product.ImageURL
        ? (product.ImageURL.startsWith('/') ? product.ImageURL : `/${product.ImageURL.replace(/^\/+/, '')}`)
        : '/HeThongChamSocCaKoi/assets/images/default_product.png';
    const detailUrl = `/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=${Number(product.ProductID)}`;
    const productName = shopEscapeHtml(String(product.Name || 'Sản phẩm'));

    return `
        <article class="market-product-card" onclick="window.location.href='${detailUrl}'">
            <div class="market-product-media">
                <img src="${imageUrl}" alt="${productName}" loading="lazy" decoding="async">
                ${stock <= 0 ? '<div class="market-stock-overlay"><span>HẾT HÀNG</span></div>' : ''}
                <button type="button"
                    class="market-product-wishlist ${isFavorite ? 'active' : ''}"
                    aria-label="${isFavorite ? 'Bỏ khỏi yêu thích' : 'Thêm vào yêu thích'}"
                    onclick="event.stopPropagation(); toggleWishlist(${Number(product.ProductID)}, this)">
                    <i data-lucide="heart" class="${isFavorite ? 'fill-current' : ''}"></i>
                </button>
            </div>

            <div class="market-product-body">
                <div class="market-product-topline">
                    <span class="market-product-category">${shopEscapeHtml(String(product.CategoryName || 'Sản phẩm'))}</span>
                    ${recommendation ? `<span class="market-product-reason">${shopEscapeHtml(recommendation)}</span>` : ''}
                    <span class="market-product-rating"><i data-lucide="star"></i>${rating}</span>
                </div>

                <h2 class="market-product-name" title="${productName}">${productName}</h2>
                <div class="market-product-seller">
                    <span class="market-product-avatar">${shopEscapeHtml(shopInitial)}</span>
                    <span>${shopEscapeHtml(shopName)}</span>
                </div>
                <div class="market-product-shop">
                    <i data-lucide="map-pin"></i>
                    <span>${shopEscapeHtml(String(product.ShopAddress || 'Toàn quốc'))}</span>
                </div>

                <div class="market-product-bottom">
                    <div class="market-product-price-row">
                        <strong class="market-product-price">${formatPrice(price)} đ</strong>
                        <span class="market-product-sold">Đã bán ${sold}</span>
                    </div>
                    <div class="market-product-stock ${stock <= 5 ? 'low' : ''}">
                        ${stock > 0 ? `Còn ${formatPrice(stock)} sản phẩm` : 'Tạm hết hàng'}
                    </div>
                    <div class="market-product-actions">
                        <button type="button"
                            class="market-add-cart"
                            ${stock <= 0 ? 'disabled' : ''}
                            onclick="event.stopPropagation(); addToCart(${Number(product.ProductID)}, 1, this.closest('.market-product-card').querySelector('img'))">
                            <i data-lucide="shopping-cart"></i>
                            ${stock > 0 ? 'Thêm vào giỏ' : 'Hết hàng'}
                        </button>
                        <button type="button"
                            class="market-buy-now"
                            aria-label="Mua ngay"
                            ${stock <= 0 ? 'disabled' : ''}
                            onclick="event.stopPropagation(); checkUserInfoBeforeBuy(${Number(product.ProductID)}, ${price})">
                            <i data-lucide="zap"></i>
                        </button>
                    </div>
                </div>
            </div>
        </article>
    `;
}

function updateToolbarResult(response, count) {
    const result = document.getElementById('toolbar-result');
    const grid = document.getElementById('products-grid');
    const previous = document.getElementById('prev-page');
    const next = document.getElementById('next-page');
    if (!result) return;

    const total = Number(response.total || count);
    const totalPages = Math.max(1, Math.ceil(total / Number(response.per_page || state.per_page)));
    if (previous) previous.disabled = state.page <= 1;
    if (next) next.disabled = state.page >= totalPages;

    if (count === 0) {
        result.textContent = 'Không tìm thấy sản phẩm phù hợp với bộ lọc.';
        if (grid) {
            grid.innerHTML = `
                <div class="commerce-empty-state">
                    <i data-lucide="package-search"></i>
                    <strong>Chưa có sản phẩm phù hợp</strong>
                    <span>Thử thay đổi từ khóa hoặc đặt lại bộ lọc.</span>
                </div>
            `;
            if (window.lucide) window.lucide.createIcons();
        }
        return;
    }

    const start = (state.page - 1) * state.per_page + 1;
    const end = start + count - 1;
    const personalized = response.personalization
        && response.personalization.active
        && response.personalization.has_wishlist_signal;
    result.innerHTML = `Hiển thị <strong>${start}–${end}</strong> trong <strong>${total}</strong> sản phẩm`
        + (personalized ? ' · Đang ưu tiên theo danh sách yêu thích' : '');
}

document.addEventListener('DOMContentLoaded', () => {
    const resetButton = document.getElementById('reset-market-filters');
    if (!resetButton) return;

    resetButton.addEventListener('click', () => {
        state = {
            ...state,
            page: 1,
            q: '',
            category: '',
            location: '',
            min_price: '',
            max_price: '',
            order_by: 'recommend',
            order_dir: 'DESC'
        };

        [
            ['search-input', ''],
            ['search-input-mobile', ''],
            ['category-filter', ''],
            ['category-filter-mobile', ''],
            ['location-filter', ''],
            ['price-min', ''],
            ['price-max', ''],
            ['sort-select', 'recommend|DESC'],
            ['sort-select-mobile', 'recommend|DESC']
        ].forEach(([id, value]) => {
            const element = document.getElementById(id);
            if (element) element.value = value;
        });

        loadProducts();
    });
});
