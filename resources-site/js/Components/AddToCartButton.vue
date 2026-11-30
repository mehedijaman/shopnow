<template>
    <div class="w-full space-y-2 sm:space-y-2.5">
        <!-- Variation selector (shown only for variable products) -->
        <ProductVariationSelector
            v-if="hasVariations"
            ref="variationSelector"
            :all-attributes="variationAttributes"
            :variations="variations"
            :parent-product="product"
            @variation-change="onVariationChange"
        />

        <!-- Quantity + Wishlist -->
        <div class="flex w-full items-center gap-2">
            <div
                class="flex min-w-0 flex-1 items-center rounded-lg border border-site-divider bg-site-surface-muted/80 p-0.5 shadow-inner dark:border-site-divider dark:bg-site-surface-muted"
            >
                <button
                    @click="decreaseQuantity"
                    type="button"
                    class="flex h-8 flex-1 items-center justify-center rounded-lg text-site-muted transition-colors hover:bg-site-surface hover:text-site-text active:scale-95 disabled:opacity-30 dark:text-site-text dark:hover:bg-site-surface-muted dark:hover:text-site-text"
                    :disabled="!canAddToCart || quantity <= 1"
                    :aria-label="__('common.decrease_quantity')"
                >
                    <i class="ri-subtract-line text-xs sm:text-sm"></i>
                </button>
                <span
                    class="flex-1 select-none text-center text-xs font-extrabold text-site-text dark:text-site-text"
                >
                    {{ quantity }}
                </span>
                <button
                    @click="increaseQuantity"
                    type="button"
                    class="flex h-8 flex-1 items-center justify-center rounded-lg text-site-muted transition-colors hover:bg-site-surface hover:text-site-text active:scale-95 disabled:opacity-30 dark:text-site-text dark:hover:bg-site-surface-muted dark:hover:text-site-text"
                    :disabled="!canAddToCart"
                    :aria-label="__('common.increase_quantity')"
                >
                    <i class="ri-add-line text-xs sm:text-sm"></i>
                </button>
            </div>

            <button
                v-if="showWishlist"
                type="button"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-site-divider bg-site-surface text-site-muted shadow-sm transition-all duration-300 hover:border-red-200 hover:text-red-500 focus:outline-none focus:ring-4 focus:ring-red-500/10 dark:border-site-divider dark:bg-site-surface-muted dark:text-site-text dark:hover:border-red-500/30 dark:hover:text-red-400"
                :aria-label="__('site.product.add_to_wishlist')"
            >
                <i class="ri-heart-line text-base leading-none"></i>
            </button>
        </div>

        <div class="flex w-full flex-col gap-2 sm:flex-row sm:gap-2.5">
            <!-- Add to Cart CTA Button (full width) -->
            <button
                @click="addToCart"
                :disabled="!canAddToCart"
                type="button"
                :class="[
                    'flex w-full items-center justify-center gap-1.5 rounded-lg px-2.5 py-2 text-[10px] font-bold shadow-sm transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-offset-1 sm:rounded-lg sm:px-4 sm:py-2.5 sm:text-xs',
                    isJustAdded
                        ? 'scale-[1.02] bg-emerald-600 text-white shadow-md ring-2 ring-emerald-500/50'
                        : canAddToCart
                          ? 'bg-site-strong text-site-on-strong hover:bg-site-primary-hover hover:shadow-md focus:ring-site-focus active:scale-[0.98] dark:bg-site-surface dark:text-site-text dark:hover:bg-site-primary-hover dark:hover:text-site-on-primary'
                          : 'cursor-not-allowed bg-site-surface-muted text-site-muted dark:bg-site-surface-muted dark:text-site-muted'
                ]"
            >
                <i
                    :class="
                        isJustAdded
                            ? 'ri-checkbox-circle-fill animate-bounce text-xs sm:text-sm'
                            : 'ri-shopping-bag-3-line text-xs sm:text-sm'
                    "
                ></i>
                <span class="truncate">{{
                    isJustAdded
                        ? __('site.product.added')
                        : hasVariations && !selectedVariation
                          ? __('site.product.select_options')
                          : __('site.product.add_to_cart')
                }}</span>
            </button>

            <!-- Order Now Button (full width) -->
            <button
                @click="orderNow"
                :disabled="!canAddToCart"
                type="button"
                :class="[
                    'flex w-full items-center justify-center gap-1.5 rounded-lg px-2.5 py-2 text-[10px] font-bold shadow-sm transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-offset-1 sm:rounded-lg sm:px-4 sm:py-2.5 sm:text-xs',
                    canAddToCart
                        ? 'bg-site-primary text-site-on-primary hover:bg-site-primary-hover hover:shadow-md focus:ring-site-focus active:scale-[0.98]'
                        : 'cursor-not-allowed bg-site-surface-muted text-site-muted dark:bg-site-surface-muted dark:text-site-muted'
                ]"
            >
                <i class="ri-flashlight-line text-xs sm:text-sm"></i>
                <span class="truncate">{{ __('site.product.buy_now') }}</span>
            </button>
        </div>

        <p
            v-if="hasVariations && !selectedVariation"
            class="text-[10px] font-medium text-amber-600 dark:text-amber-400 sm:text-[11px]"
        >
            {{ __('site.product.select_options_above') }}
        </p>
    </div>
</template>

<script setup>
import { ref, computed, nextTick, watch } from 'vue'
import { useCartStore } from '../Stores/CartStore'
import { pushAddToCart } from '../analytics/datalayer'
import ProductVariationSelector from './ProductVariationSelector.vue'

const cartStore = useCartStore()
const props = defineProps({
    product: { type: Object, required: true },
    variations: { type: Array, default: () => [] },
    variationAttributes: { type: Object, default: () => ({}) },
    bundleItems: { type: Array, default: () => [] },
    showWishlist: { type: Boolean, default: false }
})

const variationSelector = ref(null)
const selectedVariation = ref(null)
const quantity = ref(1)
const isJustAdded = ref(false)
let addedTimeout = null

const hasVariations = computed(
    () => props.product.type === 'variable' && props.variations?.length > 0
)
const hasBundle = computed(() => props.product.type === 'bundle')

watch(hasVariations, (value) => {
    if (!value) {
        selectedVariation.value = null
    }
})

const canAddToCart = computed(() => {
    if (hasBundle.value && props.product.quantity <= 0) return false
    if (props.product.quantity <= 0 && !hasVariations.value && !hasBundle.value)
        return false
    if (hasVariations.value && !selectedVariation.value) return false
    if (
        hasVariations.value &&
        selectedVariation.value &&
        (!selectedVariation.value.active ||
            selectedVariation.value.quantity <= 0)
    )
        return false
    return true
})

const effectivePrice = computed(() => {
    if (selectedVariation.value) {
        return (
            selectedVariation.value.sale_price || selectedVariation.value.price
        )
    }
    return props.product.sale_price || props.product.price
})

const onVariationChange = async (variation) => {
    selectedVariation.value = variation

    await nextTick()

    const mainImgEl = document.getElementById('mainImage')
    if (mainImgEl?.dataset.productId === String(props.product.id)) {
        if (variation && variation.image_url) {
            mainImgEl.src = variation.image_url
        } else {
            const fallbackLogo =
                document.querySelector('header img')?.src || '/logo.png'
            mainImgEl.src = props.product.image_url || fallbackLogo
        }
    }
}

const increaseQuantity = () => {
    quantity.value++
}

const decreaseQuantity = () => {
    if (quantity.value > 1) {
        quantity.value--
    }
}

function addToCart() {
    if (!canAddToCart.value) return

    const item = buildCartItem()
    cartStore.addItem(item, quantity.value)

    isJustAdded.value = true
    if (addedTimeout) clearTimeout(addedTimeout)
    addedTimeout = setTimeout(() => {
        isJustAdded.value = false
    }, 1800)

    pushAddToCart(item, quantity.value)
}

async function orderNow() {
    if (!canAddToCart.value) return

    const item = buildCartItem()
    await cartStore.addItem(item, quantity.value)
    pushAddToCart(item, quantity.value)

    window.location.href = '/cart'
}

function buildCartItem() {
    return {
        id: props.product.id,
        name: props.product.name,
        price: effectivePrice.value,
        image_url: props.product.image_url,
        product_variation_id: selectedVariation.value?.id || null,
        variation_label: selectedVariation.value
            ? generateVariationLabel()
            : null
    }
}

const generateVariationLabel = () => {
    if (!selectedVariation.value?.attribute_value_ids) return ''
    const selectedValueIds =
        selectedVariation.value.attribute_value_ids.map(Number)
    const labels = []
    for (const attr of Object.values(props.variationAttributes)) {
        for (const val of attr.values || []) {
            if (selectedValueIds.includes(Number(val.id))) {
                labels.push(`${attr.name}: ${val.value}`)
            }
        }
    }
    return labels.join(', ')
}
</script>
