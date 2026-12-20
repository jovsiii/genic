<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Discover GENIC: everyday menswear for wherever life takes you.">
    <title>GENIC — Everyday menswear</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css') }}">
    <script src="{{ asset('js/storefront.js') }}" defer></script>
</head>
<body>
    <div class="announcement">A LITTLE LESS ORDINARY. A LOT MORE YOU. <span>✳</span> GET TO KNOW GENIC</div>

    <header class="site-header storefront-header">
        <a class="wordmark" href="#top" aria-label="GENIC home">genic<span>®</span></a>
        <nav class="main-nav" aria-label="Main navigation">
            <a href="#collection">The collection</a>
            <a href="#about">Our story</a>
            <a href="#edit">The GENIC edit</a>
        </nav>
        <div class="account-nav">
            @cannot('manage-seller-orders')
                <a href="{{ route('cart') }}">CART ({{ collect(session('cart', []))->sum() }})</a>
            @endcannot
            @guest
                <a href="{{ route('login') }}">LOG IN</a>
                <a href="{{ route('register') }}">REGISTER <span aria-hidden="true">↗</span></a>
            @else
                <span class="account-greeting">HI, {{ auth()->user()->name }}</span>
                @can('manage-seller-orders')
                    <a href="{{ route('seller.orders.index') }}">SELLER SPACE</a>
                @endcan
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">LOG OUT <span aria-hidden="true">↗</span></button>
                </form>
            @endguest
        </div>
    </header>

    <main id="top">
        <section class="hero" aria-labelledby="hero-title">
            <div class="hero-copy">
                <div class="eyebrow"><span class="dot"></span> MENSWEAR FOR REAL LIFE</div>
                <h1 id="hero-title">Good clothes.<br><em>Good energy.</em></h1>
                <p>Meet the men's essentials you'll reach for again and again. Easy to wear, made to go everywhere.</p>
                <a class="button button-dark" href="#collection">EXPLORE THE COLLECTION <span aria-hidden="true">↗</span></a>
                <div class="hero-note">
                    <span class="asterisk">✳</span>
                    <span>YOUR EVERYDAY,<br><strong>LOOKING GOOD.</strong></span>
                </div>
                <span class="hero-index">01 / 03 &nbsp; — &nbsp; THE EVERYDAY EDIT</span>
            </div>
            <div class="hero-image">
                <img src="https://images.unsplash.com/photo-1488161628813-04466f872be2?auto=format&fit=crop&w=1400&q=85" alt="Man wearing a casual jacket and trousers">
                <div class="image-stamp"><span>MADE FOR</span><strong>living.</strong><span>THE GENIC WAY ↗</span></div>
                <span class="image-caption">A GOOD DAY STARTS HERE. &nbsp; / &nbsp; GENIC</span>
            </div>
        </section>

        <div class="ticker" aria-label="GENIC: wear it your way">
            <div>GOOD CLOTHES, GOOD ENERGY <span>✳</span> MADE FOR YOUR EVERY DAY <span>✳</span> WEAR IT YOUR WAY <span>✳</span> GOOD CLOTHES, GOOD ENERGY <span>✳</span></div>
        </div>

        <section class="collection section-wrap" id="collection" aria-labelledby="collection-title">
            @php
                $featuredProducts = [
                    ['name' => 'The Denim Jorts', 'category' => 'jorts', 'description' => 'Denim made for easy days.', 'image_url' => null, 'label' => 'JORTS'],
                    ['name' => 'The Everyday Shorts', 'category' => 'shorts', 'description' => 'Comfortable from morning to evening.', 'image_url' => null, 'label' => 'SHORTS'],
                    ['name' => 'The Cargo Shorts', 'category' => 'cargo-shorts', 'description' => 'A practical favorite for days out.', 'image_url' => null, 'label' => 'CARGO SHORTS'],
                ];
                $products = array_merge($featuredProducts, array_map(fn ($product) => [...$product, 'seller_item' => true], $sellerProducts));
            @endphp
            <div class="section-heading">
                <div>
                    <div class="eyebrow"><span class="dot"></span> THE GOOD STUFF</div>
                    <h2 id="collection-title">Your new <em>favorites.</em></h2>
                </div>
                <p>Good days call for great outfits.<br>Find a little something that feels like you.</p>
            </div>

            <div class="collection-bar">
                <div class="filters" role="group" aria-label="Filter collection">
                    <button class="filter active" type="button" data-filter="all" aria-pressed="true">ALL PIECES</button>
                    @foreach ($categories as $value => $label)
                        <button class="filter" type="button" data-filter="{{ $value }}" aria-pressed="false">{{ $label }}</button>
                    @endforeach
                </div>
                <span class="collection-label">THE EVERYDAY EDIT / 001</span>
            </div>

            <div class="product-grid">
                @foreach ($products as $product)
                    @php
                        $galleryImages = $product['image_urls'] ?? array_values(array_filter([$product['image_url'] ?? null]));
                        $galleryJson = json_encode($galleryImages, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                        $productSizes = $product['sizes'] ?? [];
                        $sizesJson = json_encode($productSizes, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    @endphp
                    <article class="product-card" data-category="{{ $product['category'] }}"
                        data-product-name="{{ $product['name'] }}"
                        data-product-category="{{ $product['label'] }}"
                        data-product-description="{{ $product['description'] }}"
                        data-product-price="{{ $product['price_label'] ?? '' }}"
                        data-product-id="{{ $product['id'] ?? '' }}"
                        data-product-images="{{ $galleryJson }}"
                        data-product-sizes="{{ $sizesJson }}">
                        <button class="product-trigger product-image-trigger" type="button" aria-haspopup="dialog">
                            <span class="product-image">
                                @if ($product['image_url'])
                                    <img @if ($product['seller_item'] ?? false) class="seller-product-photo" @endif src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" loading="lazy" referrerpolicy="no-referrer">
                                @else
                                    <span class="product-placeholder">IMAGE COMING SOON</span>
                                @endif
                                <span class="product-tag">{{ $product['label'] }}</span>
                            </span>
                        </button>
                        <div class="product-details">
                            <div>
                                <h3>
                                    <button class="product-trigger product-title-trigger" type="button" aria-haspopup="dialog">{{ $product['name'] }}</button>
                                </h3>
                                @if ($product['price_label'] ?? false)
                                    <p class="product-price">{{ $product['price_label'] }}</p>
                                    @cannot('manage-seller-orders')
                                    <form method="POST" action="{{ route('cart.items.store') }}" class="product-add-form">
                                        @csrf
                                        <input type="hidden" name="product_id" value="{{ $product['id'] }}">
                                        <input type="hidden" name="quantity" value="1">
                                        @if ($productSizes !== [])
                                            <label class="product-size-label" for="card-size-{{ $loop->index }}">SIZE</label>
                                            <select id="card-size-{{ $loop->index }}" name="size" required>
                                                <option value="">SELECT SIZE</option>
                                                @foreach ($productSizes as $size)
                                                    <option value="{{ $size }}">{{ $size }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                        <button class="product-add-button" type="submit">ADD TO CART <span aria-hidden="true">↗</span></button>
                                    </form>
                                    @endcannot
                                @endif
                                <p>{{ $product['description'] }}</p>
                            </div>
                            <span>0{{ $loop->iteration }}</span>
                        </div>
                    </article>
                @endforeach
            </div>
            <dialog class="product-dialog" id="product-details-dialog" aria-labelledby="product-dialog-title">
                <div class="product-dialog-layout">
                    <div class="product-dialog-gallery">
                        <div class="product-dialog-image">
                            <img id="product-dialog-photo" alt="" hidden>
                            <div class="product-placeholder" id="product-dialog-placeholder" hidden>IMAGE COMING SOON</div>
                        </div>
                        <div class="product-dialog-thumbnails" id="product-dialog-thumbnails" role="group" aria-label="More item photos" hidden></div>
                    </div>
                    <div class="product-dialog-content">
                        <button class="product-dialog-close" type="button" aria-label="Close item details">&times;</button>
                        <span class="product-dialog-category" id="product-dialog-category"></span>
                        <h2 id="product-dialog-title"></h2>
                        <p class="product-dialog-price" id="product-dialog-price" hidden></p>
                        <p id="product-dialog-description"></p>
                        @cannot('manage-seller-orders')
                            <form method="POST" action="{{ route('cart.items.store') }}" class="product-dialog-add-form" id="product-dialog-add-form" hidden>
                                @csrf
                                <input type="hidden" name="product_id" id="product-dialog-product-id">
                                <div class="product-dialog-size-field" id="product-dialog-size-field" hidden>
                                    <label for="product-dialog-size">SIZE</label>
                                    <select id="product-dialog-size" name="size" disabled></select>
                                </div>
                                <div class="product-dialog-quantity-field">
                                    <label for="product-dialog-quantity">QUANTITY</label>
                                    <input type="number" id="product-dialog-quantity" name="quantity" value="1" min="1" max="99">
                                </div>
                                <button class="product-add-button" type="submit">ADD TO CART <span aria-hidden="true">↗</span></button>
                            </form>
                        @endcannot
                        <div class="product-dialog-note"><span aria-hidden="true">✳</span> MADE FOR YOUR EVERY DAY</div>
                    </div>
                </div>
            </dialog>
            <p class="collection-footnote">A LITTLE SOMETHING FOR EVERY DAY <span>✳</span> MADE TO BE WORN YOUR WAY</p>
        </section>

        <section class="story" id="about" aria-labelledby="story-title">
            <div class="story-image">
                <img src="https://images.unsplash.com/photo-1544923246-77307dd654cb?auto=format&fit=crop&w=1200&q=85" alt="Man wearing a casual denim jacket" loading="lazy">
                <span>GOOD DAYS LOOK GOOD ON YOU. ↗</span>
            </div>
            <div class="story-copy">
                <div class="eyebrow"><span class="dot"></span> A LITTLE ABOUT US</div>
                <h2 id="story-title">Getting dressed<br>should feel <em>good.</em></h2>
                <p>GENIC is everyday menswear for the moments in between. The coffee runs, the long weekends, the plans that turn into stories.</p>
                <p>We believe the best thing you can wear is something that feels like you. So make yourself comfortable, and make it your own.</p>
                <a class="text-link" href="#edit">GET TO KNOW THE GENIC WAY <span aria-hidden="true">↗</span></a>
                <div class="story-signoff">come as you are <span>✳</span></div>
            </div>
        </section>

        <section class="edit section-wrap" id="edit" aria-labelledby="edit-title">
            <div class="edit-heading"><div class="eyebrow"><span class="dot"></span> A NOTE FROM GENIC</div><span>THE GENIC EDIT / 002</span></div>
            <h2 id="edit-title">For the life you're <em>living.</em></h2>
            <p>Not just for the big moments. For every moment in between.</p>
            <a class="button button-dark" href="#collection">FIND YOUR EVERYDAY <span aria-hidden="true">↗</span></a>
            <span class="edit-sparkle" aria-hidden="true">✳</span>
        </section>
    </main>

    <footer class="footer">
        <div class="footer-top"><div><div class="eyebrow">GOOD CLOTHES. GOOD ENERGY.</div><p>Made for you,<br>and all your days.</p></div><div class="footer-nav"><a href="#collection">The collection ↗</a><a href="#about">Our story ↗</a><a href="#top">Back to top ↑</a></div></div>
        <div class="footer-logo">genic<span>®</span></div>
        <div class="footer-bottom"><span>© {{ date('Y') }} GENIC. ALL GOOD THINGS.</span><span>MADE FOR YOUR EVERY DAY ✳</span></div>
    </footer>
</body>
</html>
