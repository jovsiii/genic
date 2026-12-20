<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Seller items — GENIC</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css') }}">
</head>
<body class="seller-dashboard">
    <div class="seller-shell">
        <aside class="seller-sidebar">
            <a class="wordmark" href="{{ route('home') }}" aria-label="GENIC home">genic<span>®</span></a>
            <div class="seller-sidebar-label">SELLER SPACE <span>✳</span></div>
            <nav aria-label="Seller navigation" class="seller-nav">
                <a href="{{ route('seller.orders.index') }}"><span aria-hidden="true">▦</span> Orders</a>
                <a class="seller-nav-current" href="{{ route('seller.items.index') }}" aria-current="page"><span aria-hidden="true">＋</span> Items <span>↗</span></a>
                <a href="{{ route('home') }}"><span aria-hidden="true">↗</span> View storefront</a>
            </nav>
            <div class="seller-sidebar-footer">
                <span>THE GENIC WAY</span>
                <p>Good clothes.<br><em>Good energy.</em></p>
            </div>
        </aside>

        <div class="seller-main">
            <header class="seller-topbar">
                <div><span class="seller-topbar-label">SELLER SPACE</span><span class="seller-topbar-divider">/</span> ITEMS</div>
                <div class="seller-topbar-account">
                    <span>{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit">LOG OUT <span aria-hidden="true">↗</span></button>
                    </form>
                </div>
            </header>

            <main class="seller-content">
                <div class="seller-page-heading">
                    <div>
                        <div class="eyebrow"><span class="dot"></span> BUILD YOUR COLLECTION</div>
                        <h1>Add an <em>item.</em></h1>
                        <p>Add pieces to your storefront. Items appear in the collection as soon as you save them.</p>
                    </div>
                    <a class="seller-store-link" href="{{ route('home') }}#collection">VIEW STOREFRONT <span aria-hidden="true">↗</span></a>
                </div>

                @if (session('success'))
                    <p class="seller-notice seller-notice-success" role="status">{{ session('success') }}</p>
                @endif

                <section class="seller-items-section" aria-labelledby="seller-add-item-heading">
                    <div class="seller-section-heading">
                        <div><div class="eyebrow"><span class="dot"></span> NEW PIECE</div><h2 id="seller-add-item-heading">Item details<span>.</span></h2></div>
                    </div>

                    <form method="POST" action="{{ route('seller.items.store') }}" enctype="multipart/form-data" class="seller-item-form">
                        @csrf
                        <div class="seller-item-field">
                            <label for="name">ITEM NAME</label>
                            <input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="120" required aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" @error('name') aria-describedby="name-error" @enderror>
                            @error('name') <p class="field-error" id="name-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="seller-item-field">
                            <label for="category">CATEGORY</label>
                            <select id="category" name="category" data-new-category-option="{{ $newCategoryOption }}" required aria-invalid="{{ $errors->has('category') ? 'true' : 'false' }}" @error('category') aria-describedby="category-error" @enderror>
                                @foreach ($categories as $value => $label)
                                    <option value="{{ $value }}" @selected(old('category', 'tshirts') === $value)>{{ $label }}</option>
                                @endforeach
                                <option value="{{ $newCategoryOption }}" @selected(old('category') === $newCategoryOption)>ADD A CATEGORY</option>
                            </select>
                            @error('category') <p class="field-error" id="category-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="seller-item-field seller-item-field-wide" id="new-category-field" hidden>
                            <label for="new_category">NEW CATEGORY NAME</label>
                            <input id="new_category" name="new_category" type="text" value="{{ old('new_category') }}" maxlength="50" aria-invalid="{{ $errors->has('new_category') ? 'true' : 'false' }}" aria-describedby="new-category-help @error('new_category') new-category-error @enderror" disabled>
                            <p class="field-help" id="new-category-help">This category will be saved and available for future items.</p>
                            @error('new_category') <p class="field-error" id="new-category-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="seller-item-field seller-item-field-wide">
                            <label for="description">DESCRIPTION</label>
                            <textarea id="description" name="description" maxlength="500" required aria-invalid="{{ $errors->has('description') ? 'true' : 'false' }}" @error('description') aria-describedby="description-error" @enderror>{{ old('description') }}</textarea>
                            @error('description') <p class="field-error" id="description-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="seller-item-field seller-item-field-wide">
                            <label for="images">UPLOAD ITEM PHOTOS <span>(OPTIONAL, MULTIPLE, JPG, PNG OR WEBP; MAX 2 MB EACH)</span></label>
                            <input id="images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple aria-invalid="{{ ($errors->has('images') || $errors->has('images.*')) ? 'true' : 'false' }}" aria-describedby="images-help @if ($errors->has('images') || $errors->has('images.*')) images-error @endif">
                            <p class="field-help" id="images-help">Choose as many photos as you need. Preview them below and remove any that are wrong before adding the item, or enter one image URL instead.</p>
                            @if ($errors->has('images') || $errors->has('images.*'))
                                <p class="field-error" id="images-error" role="alert">{{ $errors->first('images') ?: $errors->first('images.*') }}</p>
                            @endif
                            <p class="field-help" id="image-selection-status" role="status" aria-live="polite"></p>
                            <div class="seller-image-previews" id="image-previews" role="list" aria-label="Selected item photos" aria-live="polite" hidden></div>
                        </div>
                        <div class="seller-item-field seller-item-field-wide">
                            <label for="image_url">IMAGE URL <span>(OPTIONAL, HTTPS ONLY)</span></label>
                            <input id="image_url" name="image_url" type="url" value="{{ old('image_url') }}" maxlength="2048" placeholder="https://example.com/item.jpg" aria-invalid="{{ $errors->has('image_url') ? 'true' : 'false' }}" @error('image_url') aria-describedby="image-url-error" @enderror>
                            @error('image_url') <p class="field-error" id="image-url-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <button class="seller-item-submit" type="submit">ADD TO STOREFRONT <span aria-hidden="true">↗</span></button>
                    </form>
                </section>

                <section class="seller-items-section" aria-labelledby="seller-items-heading">
                    <div class="seller-section-heading">
                        <div><div class="eyebrow"><span class="dot"></span> YOUR COLLECTION</div><h2 id="seller-items-heading">Added items<span>.</span></h2></div>
                        <span class="seller-order-count">{{ count($products) }} {{ count($products) === 1 ? 'ITEM' : 'ITEMS' }}</span>
                    </div>
                    @if (count($products) > 0)
                        <div class="seller-product-grid">
                            @foreach ($products as $product)
                                <article class="seller-product-card">
                                    <div class="seller-product-image">
                                        @if ($product['image_url'])
                                            <img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" loading="lazy" referrerpolicy="no-referrer">
                                        @else
                                            <div class="product-placeholder">IMAGE COMING SOON</div>
                                        @endif
                                    </div>
                                    <div class="seller-product-details">
                                        <span class="seller-field-label">{{ $categories[$product['category']] }}</span>
                                        <h3>{{ $product['name'] }}</h3>
                                        <p>{{ $product['description'] }}</p>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @else
                        <div class="seller-empty">
                            <div class="seller-empty-icon" aria-hidden="true">✳</div>
                            <h3>No items added yet.</h3>
                            <p>Use the form above to add your first piece to the storefront.</p>
                        </div>
                    @endif
                </section>
                <footer class="seller-footer"><span>© {{ date('Y') }} GENIC. ALL GOOD THINGS.</span><span>GOOD CLOTHES. GOOD ENERGY. ✳</span></footer>
            </main>
        </div>
    </div>
    <script src="{{ asset('js/seller-items.js') }}" defer></script>
</body>
</html>
