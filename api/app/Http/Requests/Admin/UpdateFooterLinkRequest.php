<?php

namespace App\Http\Requests\Admin;

/**
 * Ganti utuh satu tautan footer. Aturannya sama persis dengan
 * `StoreFooterLinkRequest`, karena aturan `value` bergantung pada `type`
 * dan PATCH sebagian akan bisa mengganti jenis tanpa memeriksa nilainya.
 */
class UpdateFooterLinkRequest extends StoreFooterLinkRequest {}
