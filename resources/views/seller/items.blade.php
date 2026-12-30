<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Seller items — GENIC</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v={{ md5_file(public_path('favicon.png')) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css').'?v='.md5_file(public_path('css/storefront.css')) }}">
</head>
<body class="seller-dashboard">
    <div class="seller-shell">
        <aside class="seller-sidebar">
            <a class="wordmark" href="{{ route('home') }}" aria-label="GENIC home">genic<span>®</span></a>
            <div class="seller-sidebar-label">SELLER SPACE <span>✳</span></div>
            <nav aria-label="Seller navigation" class="seller-nav">
                <a href="{{ route('seller.orders.index') }}"><span aria-hidden="true">▦</span> Orders</a>
                <a class="seller-nav-current" href="{{ route('seller.items.index') }}" aria-current="page"><span aria-hidden="true">＋</span> Items <span>↗</span></a>
                <a href="{{ route('home') }}#collection"><span aria-hidden="true">↗</span> View storefront</a>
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
                        @if ($editProduct)
                            <h1>Edit an <em>item.</em></h1>
                            <p>Update this item's details and manage its photos.</p>
                        @else
                            <h1>Add an <em>item.</em></h1>
                            <p>Add pieces to your storefront. Items appear in the collection as soon as you save them.</p>
                        @endif
                    </div>
                    <a class="seller-store-link" href="{{ route('home') }}#collection">VIEW STOREFRONT <span aria-hidden="true">↗</span></a>
                </div>

                @if (session('success'))
                    <p class="seller-notice seller-notice-success" role="status">{{ session('success') }}</p>
                @endif

                @if ($editProduct)
                    @php
                        $editPrice = $editProduct['price_cents'] === null ? '' : number_format($editProduct['price_cents'] / 100, 2, '.', '');
                        $editSizes = (array) old('sizes', $editProduct['sizes'] ?? []);
                        $existingImageUrls = $editProduct['image_urls'] ?? (($editProduct['image_url'] ?? null) === null ? [] : [$editProduct['image_url']]);
                        $keptImageUrls = (array) old('keep_image_urls', $existingImageUrls);
                    @endphp
                    <section class="seller-items-section" aria-labelledby="seller-edit-item-heading">
                        <div class="seller-section-heading">
                            <div><div class="eyebrow"><span class="dot"></span> EDIT PIECE</div><h2 id="seller-edit-item-heading">Item details<span>.</span></h2></div>
                        </div>

                        <form method="POST" action="{{ route('seller.items.update', $editProductId) }}" enctype="multipart/form-data" class="seller-item-form">
                            @csrf
                            @method('PUT')
                            <div class="seller-item-field">
                                <label for="edit-item-name">ITEM NAME</label>
                                <input id="edit-item-name" name="name" type="text" value="{{ old('name', $editProduct['name']) }}" maxlength="120" required aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" @error('name') aria-describedby="edit-item-name-error" @enderror>
                                @error('name') <p class="field-error" id="edit-item-name-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="seller-item-field">
                                <label for="edit-item-category">CATEGORY</label>
                                <select id="edit-item-category" name="category" required aria-invalid="{{ $errors->has('category') ? 'true' : 'false' }}" @error('category') aria-describedby="edit-item-category-error" @enderror>
                                    @foreach ($categories as $value => $label)
                                        <option value="{{ $value }}" @selected(old('category', $editProduct['category']) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('category') <p class="field-error" id="edit-item-category-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="seller-item-field">
                                <label for="edit-item-price">PRICE <span>(PHP)</span></label>
                                <input id="edit-item-price" name="price" type="number" step="0.01" min="0.01" max="99999999.99" value="{{ old('price', $editPrice) }}" required aria-invalid="{{ $errors->has('price') ? 'true' : 'false' }}" @error('price') aria-describedby="edit-item-price-error" @enderror>
                                @error('price') <p class="field-error" id="edit-item-price-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="seller-item-field" data-single-stock-field @if ($editSizes !== []) hidden @endif>
                                <label for="edit-item-stock">QUANTITY IN STOCK</label>
                                <input id="edit-item-stock" name="stock_quantity" type="number" min="0" max="999999" step="1" value="{{ old('stock_quantity', $editProduct['stock_quantity']) }}" @required($editSizes === []) @disabled($editSizes !== []) aria-invalid="{{ $errors->has('stock_quantity') ? 'true' : 'false' }}" @error('stock_quantity') aria-describedby="edit-item-stock-error" @enderror>
                                @error('stock_quantity') <p class="field-error" id="edit-item-stock-error" role="alert">{{ $message }}</p> @enderror
                                <p class="field-help">Used for items without sizes. Stock is deducted when you accept an order.</p>
                            </div>
                            <fieldset class="seller-item-field seller-item-field-wide seller-size-options" aria-invalid="{{ ($errors->has('sizes') || $errors->has('sizes.*')) ? 'true' : 'false' }}" aria-describedby="edit-sizes-help @if ($errors->has('sizes') || $errors->has('sizes.*')) edit-sizes-error @endif">
                                <legend>AVAILABLE SIZES <span>(OPTIONAL)</span></legend>
                                <p class="field-help" id="edit-sizes-help">Choose the sizes customers can order. Leave all unchecked for items without size options.</p>
                                <div class="seller-size-checkboxes">
                                    @foreach ($sizes as $size)
                                        <label class="seller-size-option">
                                            <input type="checkbox" name="sizes[]" value="{{ $size }}" @checked(in_array($size, $editSizes, true))>
                                            <span>{{ $size }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @if ($errors->has('sizes') || $errors->has('sizes.*'))
                                    <p class="field-error" id="edit-sizes-error" role="alert">{{ $errors->first('sizes') ?: $errors->first('sizes.*') }}</p>
                                @endif
                            </fieldset>
                            <div class="seller-item-field seller-item-field-wide seller-size-stock-fields" data-size-stock-fields @if ($editSizes === []) hidden @endif>
                                <p class="field-help">Set stock separately for each size. Pending orders do not reserve stock; inventory is deducted when you accept an order.</p>
                                @error('stock_by_size') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                <div class="seller-size-stock-grid">
                                    @foreach ($sizes as $size)
                                        @php
                                            $sizeSelected = in_array($size, $editSizes, true);
                                        @endphp
                                        <div class="seller-size-stock-field" data-size-stock-field data-stock-size="{{ $size }}" @if (! $sizeSelected) hidden @endif>
                                            <label for="edit-stock-size-{{ $loop->index }}">SIZE {{ $size }} STOCK</label>
                                            <input id="edit-stock-size-{{ $loop->index }}" name="stock_by_size[{{ $size }}]" type="number" min="0" max="999999" step="1" value="{{ old('stock_by_size.'.$size, $editProduct['stock_by_size'][$size] ?? 0) }}" @required($sizeSelected) @disabled(! $sizeSelected) aria-invalid="{{ $errors->has('stock_by_size.'.$size) ? 'true' : 'false' }}" @if ($errors->has('stock_by_size.'.$size)) aria-describedby="edit-stock-size-error-{{ $loop->index }}" @endif>
                                            @if ($errors->has('stock_by_size.'.$size))
                                                <p class="field-error" id="edit-stock-size-error-{{ $loop->index }}" role="alert">{{ $errors->first('stock_by_size.'.$size) }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="seller-item-field seller-item-field-wide">
                                <label for="edit-item-description">DESCRIPTION</label>
                                <textarea id="edit-item-description" name="description" maxlength="500" required aria-invalid="{{ $errors->has('description') ? 'true' : 'false' }}" @error('description') aria-describedby="edit-item-description-error" @enderror>{{ old('description', $editProduct['description']) }}</textarea>
                                @error('description') <p class="field-error" id="edit-item-description-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="seller-item-field seller-item-field-wide">
                                <span class="seller-field-label">EXISTING PHOTOS</span>
                                @if ($existingImageUrls !== [])
                                    <p class="field-help">Uncheck a photo to remove it from this item. Keep at least one photo, or upload a replacement.</p>
                                    <div class="seller-image-previews" role="list" aria-label="Existing item photos">
                                        @foreach ($existingImageUrls as $imageUrl)
                                            <div class="seller-image-preview" role="listitem">
                                                <img src="{{ $imageUrl }}" alt="{{ $editProduct['name'] }} photo {{ $loop->iteration }}" loading="lazy" referrerpolicy="no-referrer">
                                                <label class="seller-image-preview-keep">
                                                    <input type="checkbox" name="keep_image_urls[]" value="{{ $imageUrl }}" @checked(in_array($imageUrl, $keptImageUrls, true))>
                                                    KEEP PHOTO
                                                </label>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="field-help">This item has no saved photos yet. Upload at least one below.</p>
                                @endif
                                <label for="edit-images">ADD NEW PHOTOS <span>(OPTIONAL, JPG, PNG OR WEBP; MAX 2 MB EACH)</span></label>
                                <input id="edit-images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple aria-invalid="{{ ($errors->has('images') || $errors->has('images.*')) ? 'true' : 'false' }}" aria-describedby="edit-images-help @if ($errors->has('images') || $errors->has('images.*')) edit-images-error @endif">
                                <p class="field-help" id="edit-images-help">New photos are added after the photos you keep.</p>
                                @if ($errors->has('images') || $errors->has('images.*'))
                                    <p class="field-error" id="edit-images-error" role="alert">{{ $errors->first('images') ?: $errors->first('images.*') }}</p>
                                @endif
                                <p class="field-help" id="image-selection-status" role="status" aria-live="polite"></p>
                                <div class="seller-image-previews" id="image-previews" role="list" aria-label="New photo previews" aria-live="polite" hidden></div>
                            </div>
                            <button class="seller-item-submit" type="submit">SAVE CHANGES <span aria-hidden="true">↗</span></button>
                            <a class="seller-item-cancel" href="{{ route('seller.items.index') }}">CANCEL</a>
                        </form>
                    </section>
                @else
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
                            <div class="seller-item-field">
                                <label for="price">PRICE <span>(PHP)</span></label>
                                <input id="price" name="price" type="number" step="0.01" min="0.01" max="99999999.99" value="{{ old('price') }}" required aria-invalid="{{ $errors->has('price') ? 'true' : 'false' }}" @error('price') aria-describedby="price-error" @enderror>
                                @error('price') <p class="field-error" id="price-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="seller-item-field" data-single-stock-field>
                                <label for="stock-quantity">QUANTITY IN STOCK</label>
                                <input id="stock-quantity" name="stock_quantity" type="number" min="0" max="999999" step="1" value="{{ old('stock_quantity', 0) }}" required aria-invalid="{{ $errors->has('stock_quantity') ? 'true' : 'false' }}" @error('stock_quantity') aria-describedby="stock-quantity-error" @enderror>
                                @error('stock_quantity') <p class="field-error" id="stock-quantity-error" role="alert">{{ $message }}</p> @enderror
                                <p class="field-help">Used for items without sizes. Stock is deducted when you accept an order.</p>
                            </div>
                            <fieldset class="seller-item-field seller-item-field-wide seller-size-options" aria-invalid="{{ ($errors->has('sizes') || $errors->has('sizes.*')) ? 'true' : 'false' }}" aria-describedby="sizes-help @if ($errors->has('sizes') || $errors->has('sizes.*')) sizes-error @endif">
                                <legend>AVAILABLE SIZES <span>(OPTIONAL)</span></legend>
                                <p class="field-help" id="sizes-help">Choose the sizes customers can order. Leave all unchecked for items without size options.</p>
                                <div class="seller-size-checkboxes">
                                    @foreach ($sizes as $size)
                                        <label class="seller-size-option">
                                            <input type="checkbox" name="sizes[]" value="{{ $size }}" @checked(in_array($size, (array) old('sizes', []), true))>
                                            <span>{{ $size }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @if ($errors->has('sizes') || $errors->has('sizes.*'))
                                    <p class="field-error" id="sizes-error" role="alert">{{ $errors->first('sizes') ?: $errors->first('sizes.*') }}</p>
                                @endif
                            </fieldset>
                            @php
                                $selectedSizes = (array) old('sizes', []);
                            @endphp
                            <div class="seller-item-field seller-item-field-wide seller-size-stock-fields" data-size-stock-fields @if ($selectedSizes === []) hidden @endif>
                                <p class="field-help">Set stock separately for each size. Pending orders do not reserve stock; inventory is deducted when you accept an order.</p>
                                @error('stock_by_size') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                <div class="seller-size-stock-grid">
                                    @foreach ($sizes as $size)
                                        @php
                                            $sizeSelected = in_array($size, $selectedSizes, true);
                                        @endphp
                                        <div class="seller-size-stock-field" data-size-stock-field data-stock-size="{{ $size }}" @if (! $sizeSelected) hidden @endif>
                                            <label for="stock-size-{{ $loop->index }}">SIZE {{ $size }} STOCK</label>
                                            <input id="stock-size-{{ $loop->index }}" name="stock_by_size[{{ $size }}]" type="number" min="0" max="999999" step="1" value="{{ old('stock_by_size.'.$size, 0) }}" @required($sizeSelected) @disabled(! $sizeSelected) aria-invalid="{{ $errors->has('stock_by_size.'.$size) ? 'true' : 'false' }}" @if ($errors->has('stock_by_size.'.$size)) aria-describedby="stock-size-error-{{ $loop->index }}" @endif>
                                            @if ($errors->has('stock_by_size.'.$size))
                                                <p class="field-error" id="stock-size-error-{{ $loop->index }}" role="alert">{{ $errors->first('stock_by_size.'.$size) }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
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
                                <label for="images">UPLOAD ITEM PHOTOS <span>(REQUIRED, MULTIPLE, JPG, PNG OR WEBP; MAX 2 MB EACH)</span></label>
                                <input id="images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required aria-invalid="{{ ($errors->has('images') || $errors->has('images.*')) ? 'true' : 'false' }}" aria-describedby="images-help @if ($errors->has('images') || $errors->has('images.*')) images-error @endif">
                                <p class="field-help" id="images-help">Choose at least one photo. Preview it below and remove it if it is wrong before adding the item.</p>
                                @if ($errors->has('images') || $errors->has('images.*'))
                                    <p class="field-error" id="images-error" role="alert">{{ $errors->first('images') ?: $errors->first('images.*') }}</p>
                                @endif
                                <p class="field-help" id="image-selection-status" role="status" aria-live="polite"></p>
                                <div class="seller-image-previews" id="image-previews" role="list" aria-label="Selected item photos" aria-live="polite" hidden></div>
                            </div>
                            <button class="seller-item-submit" type="submit">ADD TO STOREFRONT <span aria-hidden="true">↗</span></button>
                        </form>
                    </section>
                @endif

                <section class="seller-items-section" aria-labelledby="seller-items-heading">
                    <div class="seller-section-heading">
                        <div><div class="eyebrow"><span class="dot"></span> YOUR COLLECTION</div><h2 id="seller-items-heading">Added items<span>.</span></h2></div>
                        <span class="seller-order-count">{{ count($products) }} {{ count($products) === 1 ? 'ITEM' : 'ITEMS' }}</span>
                    </div>
                    @if (count($products) > 0)
                        @php
                            $productCategoryCounts = collect($products)->countBy('category');
                        @endphp
                        <div class="seller-item-category-filters" role="group" aria-label="Filter added items by category">
                            <button type="button" class="seller-item-category-filter is-active" data-seller-category-filter="all" aria-pressed="true">
                                ALL ITEMS <span>{{ count($products) }}</span>
                            </button>
                            @foreach ($categories as $categoryKey => $categoryLabel)
                                @if ($productCategoryCounts->has($categoryKey))
                                    <button type="button" class="seller-item-category-filter" data-seller-category-filter="{{ $categoryKey }}" aria-pressed="false">
                                        {{ $categoryLabel }} <span>{{ $productCategoryCounts->get($categoryKey) }}</span>
                                    </button>
                                @endif
                            @endforeach
                        </div>
                        <div class="seller-product-grid">
                            @foreach ($products as $id => $product)
                                <article class="seller-product-card" data-seller-product-category="{{ $product['category'] }}">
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
                                        @if ($product['price_cents'] !== null)
                                            <p class="seller-product-price">₱{{ number_format($product['price_cents'] / 100, 2) }}</p>
                                        @else
                                            <p class="seller-product-price seller-product-price-missing">PRICE NOT SET</p>
                                        @endif
                                        @if (! empty($product['sizes']))
                                            <p>Available sizes: {{ implode(', ', $product['sizes']) }}</p>
                                            <p class="seller-product-stock">STOCK:
                                                @foreach ($product['sizes'] as $size)
                                                    {{ $size }}: {{ $product['stock_by_size'][$size] ?? 0 }}@if (! $loop->last) · @endif
                                                @endforeach
                                            </p>
                                        @else
                                            <p class="seller-product-stock">{{ $product['stock_quantity'] }} in stock{{ $product['stock_quantity'] === 0 ? ' · SOLD' : '' }}</p>
                                        @endif
                                        <p>{{ $product['description'] }}</p>
                                        <div class="seller-product-actions">
                                            <a class="seller-product-edit" href="{{ route('seller.items.edit', $id) }}">EDIT ITEM</a>
                                            <form method="POST" action="{{ route('seller.items.destroy', $id) }}" onsubmit="return confirm('Delete this item from the storefront?');">
                                                @csrf
                                                @method('DELETE')
                                                <button class="seller-product-delete" type="submit">DELETE ITEM</button>
                                            </form>
                                        </div>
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
    <script src="{{ asset('js/seller-items.js').'?v='.md5_file(public_path('js/seller-items.js')) }}" defer></script>
</body>
</html>
