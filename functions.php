<?php
/**
 * Print3D Shop — funcții temă.
 */

defined( 'ABSPATH' ) || exit;

define( 'P3D_VER', wp_get_theme()->get( 'Version' ) );
define( 'P3D_URI', get_template_directory_uri() );

require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/data.php';
require_once __DIR__ . '/inc/form.php';
require_once __DIR__ . '/inc/shop.php';
require_once __DIR__ . '/inc/personalizare.php';
require_once __DIR__ . '/inc/recenzii.php';
require_once __DIR__ . '/inc/link-views.php';
require_once __DIR__ . '/inc/fisa-service.php';
require_once __DIR__ . '/inc/fisa-pdf.php';
require_once __DIR__ . '/inc/oferta-printare.php';
require_once __DIR__ . '/inc/oferta-pdf.php';
require_once __DIR__ . '/inc/oferta-accept.php';
require_once __DIR__ . '/inc/oferta-smartbill.php';
require_once __DIR__ . '/inc/perf.php';
require_once __DIR__ . '/inc/modele.php';
require_once __DIR__ . '/inc/furnizor-dkw.php';
require_once __DIR__ . '/inc/cont.php';
require_once __DIR__ . '/inc/fanbox.php';
require_once __DIR__ . '/inc/filamente-rapid.php';
require_once __DIR__ . '/inc/admin-email.php';

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ) );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'woocommerce' );
	register_nav_menus( array( 'primary' => 'Meniu principal' ) );
} );

/**
 * Stiluri și scripturi proprii; scoatem ce lasă în urmă tema veche.
 */
add_action( 'wp_enqueue_scripts', function () {
	// Fonturile se scriu direct în pagină (inc/perf.php).
	// Stilul temei se scrie direct în pagină: fără cerere separată care să blocheze afișarea pe mobil.
	wp_register_style( 'p3d-main', false, array(), P3D_VER );
	wp_enqueue_style( 'p3d-main' );
	wp_add_inline_style( 'p3d-main', (string) file_get_contents( get_template_directory() . '/assets/css/main.css' ) ); // phpcs:ignore
	wp_enqueue_script( 'p3d-main', P3D_URI . '/assets/js/main.js', array(), P3D_VER, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}, 20 );

add_action( 'wp_enqueue_scripts', function () {
	global $wp_styles, $wp_scripts;
	$drop = array( 'trx_addons', 'trx-addons', 'revslider', 'rs-plugin', 'tp-tools', 'tinvwl', 'whatsapp', 'wacc' );
	foreach ( array( $wp_styles, $wp_scripts ) as $reg ) {
		if ( ! $reg ) {
			continue;
		}
		foreach ( (array) $reg->queue as $handle ) {
			foreach ( $drop as $needle ) {
				if ( false !== stripos( $handle, $needle ) ) {
					wp_dequeue_style( $handle );
					wp_dequeue_script( $handle );
				}
			}
		}
	}
}, 999 );

add_action( 'wp_head', function () {
	$fonts = array( 'space-grotesk-ro-var', 'dm-sans-ro-var' );
	foreach ( $fonts as $f ) {
		printf( '<link rel="preload" href="%s/assets/fonts/%s.woff2" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( P3D_URI ), esc_attr( $f ) );
	}
	echo '<meta name="theme-color" content="#f7f5f2">' . "\n";
	printf( '<link rel="icon" href="%s/assets/img/favicon.svg" type="image/svg+xml">' . "\n", esc_url( P3D_URI ) );
	if ( ! has_site_icon() ) {
		printf( '<link rel="icon" href="%1$s/assets/img/icon-32.png" sizes="32x32"><link rel="apple-touch-icon" href="%1$s/assets/img/icon-180.png">' . "\n", esc_url( P3D_URI ) );
	}
}, 2 );

/**
 * Pictograma site-ului (favicon, bara de admin, ecranul telefonului) = semnul din logo.
 */
add_filter( 'get_site_icon_url', function ( $url, $size ) {
	$size = (int) $size;
	$file = $size <= 32 ? 32 : ( $size <= 180 ? 180 : ( $size <= 192 ? 192 : 512 ) );
	return P3D_URI . '/assets/img/icon-' . $file . '.png';
}, 10, 2 );

remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );

/**
 * Tipul „Servicii” (cpt_services) era creat de pluginul temei vechi.
 * Îl înregistrăm noi, cu același nume și aceeași adresă (/services/…), ca URL-urile să rămână.
 */
add_action( 'init', function () {
	if ( post_type_exists( 'cpt_services' ) ) {
		return;
	}
	register_post_type( 'cpt_services', array(
		'label'        => 'Servicii',
		'public'       => true,
		'show_in_rest' => true,
		'menu_icon'    => 'dashicons-admin-tools',
		'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
		'rewrite'      => array( 'slug' => 'services', 'with_front' => false ),
		'has_archive'  => false,
	) );
}, 20 );

/**
 * Gravura laser e scoasă momentan: trimitem temporar (302) spre pagina de servicii.
 */
add_action( 'template_redirect', function () {
	if ( is_singular( 'cpt_services' ) && in_array( get_post_field( 'post_name', get_queried_object_id() ), p3d_hidden_services(), true ) ) {
		wp_safe_redirect( home_url( '/our-services/' ), 302 );
		exit;
	}
} );

/**
 * SEO: pagini care nu trebuie să apară în Google (coș, finalizare comandă, cont, pagina duplicat de termeni)
 * și serviciile ascunse — noindex și scoase din sitemap (Rank Math).
 */
function p3d_seo_hidden_slugs() {
	return array_merge( array( 'cart', 'checkout', 'my-account', 'contul-meu', 'privacy-policy' ), p3d_hidden_services() );
}

add_filter( 'rank_math/frontend/robots', function ( $robots ) {
	if ( is_singular() && in_array( get_post_field( 'post_name', get_queried_object_id() ), p3d_seo_hidden_slugs(), true ) ) {
		$robots['index'] = 'noindex';
	}
	return $robots;
} );

add_filter( 'rank_math/sitemap/entry', function ( $url, $type, $object ) {
	if ( 'post' === $type && is_object( $object ) ) {
		$slug = $object->post_name ?? ( isset( $object->ID ) ? get_post_field( 'post_name', $object->ID ) : '' );
		if ( in_array( $slug, p3d_seo_hidden_slugs(), true ) ) {
			return false;
		}
	}
	return $url;
}, 10, 3 );

// După fiecare versiune nouă a temei, golim cache-ul sitemap-ului Rank Math.
add_action( 'admin_init', function () {
	if ( get_option( 'p3d_sitemap_ver' ) === P3D_VER ) {
		return;
	}
	if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage();
	}
	update_option( 'p3d_sitemap_ver', P3D_VER, false );
} );

/**
 * Produsele scoase temporar (ciornă) trimit 301 spre /magazin/, ca să nu se piardă vizitele din Google.
 */
add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore

	// Adrese vechi (tema anterioară) care încă apar în Google: le trimitem spre pagina nouă potrivită.
	$old = array(
		'home-printing-services'     => '/services/printare-3d-personalizata/',
		'portfolio/plastic-printing' => '/services/printare-3d-personalizata/',
		'portfolio/metal-printing'   => '/services/printare-3d-personalizata/',
		'portfolio/3d-wall-panels'   => '/services/printare-3d-personalizata/',
		'portfolio_group/robots'     => '/services/printare-3d-personalizata/',
		'services_group/servicii'    => '/our-services/',
	);
	foreach ( $old as $from => $to ) {
		if ( $path === $from || 0 === strpos( $path, $from . '/' ) ) {
			wp_safe_redirect( home_url( $to ), 301 );
			exit;
		}
	}

	$slug = sanitize_title( basename( $path ) );
	if ( '' === $slug ) {
		return;
	}
	$found = get_posts( array( 'post_type' => 'product', 'name' => $slug, 'post_status' => array( 'draft', 'private', 'pending' ), 'numberposts' => 1, 'fields' => 'ids' ) );
	if ( $found ) {
		wp_safe_redirect( home_url( '/magazin/' ), 301 );
		exit;
	}
} );

/**
 * Date structurate LocalBusiness (adresă, telefon, program) pe prima pagină și la Contact.
 */
add_action( 'wp_head', function () {
	if ( ! is_front_page() && ! is_page( 'contacts' ) && ! is_singular( 'cpt_services' ) ) {
		return;
	}
	$data = array(
		'@context'                  => 'https://schema.org',
		'@type'                     => 'LocalBusiness',
		'@id'                       => home_url( '/#business' ),
		'name'                      => 'Print 3D Shop',
		'alternateName'             => array( 'Print3D Shop', 'print3dshop', 'print3dshop.ro' ),
		'description'               => 'Service și reparații imprimante 3D, printare 3D la comandă, proiectare 3D, scanare 3D, prelucrare CNC și matrițe în București.',
		'url'                       => home_url( '/' ),
		'telephone'                 => '+' . preg_replace( '/\D/', '', p3d_opt( 'whatsapp' ) ),
		'email'                     => p3d_opt( 'email' ),
		'image'                     => P3D_URI . '/assets/img/icon-512.png',
		'address'                   => array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => 'Șoseaua Iancului nr. 53',
			'addressLocality' => 'București',
			'addressRegion'   => 'București',
			'postalCode'      => '021884',
			'addressCountry'  => 'RO',
		),
		'hasMap'                    => 'https://www.google.com/maps?cid=6448232225682744552',
		'sameAs'                    => array( 'https://www.google.com/maps?cid=6448232225682744552' ),
		'openingHoursSpecification' => array(
			array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ),
				'opens'     => '09:00',
				'closes'    => '18:00',
			),
		),
	);
	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
}, 31 );

/**
 * Titlul și descrierea din Google pentru paginile de servicii (din inc/data.php, câmpul 'seo').
 */
function p3d_service_seo( $i ) {
	if ( ! is_singular( 'cpt_services' ) ) {
		return null;
	}
	$s = p3d_service( get_post_field( 'post_name', get_queried_object_id() ) );
	return $s['seo'][ $i ] ?? null;
}
add_filter( 'rank_math/frontend/title', function ( $t ) {
	return p3d_service_seo( 0 ) ?? $t;
}, 20 );
add_filter( 'rank_math/frontend/description', function ( $d ) {
	return p3d_service_seo( 1 ) ?? $d;
}, 20 );
add_filter( 'rank_math/opengraph/facebook/og_title', function ( $t ) {
	return p3d_service_seo( 0 ) ?? $t;
}, 20 );
add_filter( 'rank_math/opengraph/facebook/og_description', function ( $d ) {
	return p3d_service_seo( 1 ) ?? $d;
}, 20 );

/**
 * Service ca date structurate pe paginile de servicii (furnizor = afacerea locală, zonă = București + România).
 */
add_action( 'wp_head', function () {
	if ( ! is_singular( 'cpt_services' ) ) {
		return;
	}
	$slug = get_post_field( 'post_name', get_queried_object_id() );
	$s    = p3d_service( $slug );
	if ( ! $s ) {
		return;
	}
	$data = array(
		'@context'    => 'https://schema.org',
		'@type'       => 'Service',
		'name'        => trim( $s['h1a'] . ' ' . $s['h1b'] ),
		'serviceType' => $s['label'],
		'description' => $s['lead'],
		'url'         => get_permalink(),
		'provider'    => array( '@id' => home_url( '/#business' ) ),
		'areaServed'  => array(
			array( '@type' => 'City', 'name' => 'București' ),
			array( '@type' => 'Country', 'name' => 'România' ),
		),
	);
	$key = array_search( $slug, wp_list_pluck( p3d_prices(), 'service' ), true );
	if ( $key ) {
		$offers = array();
		foreach ( p3d_prices()[ $key ]['rows'] as $r ) {
			if ( preg_match( '/([0-9]+(?:,[0-9]+)?)\s*lei/u', $r[2], $m ) ) {
				$offers[] = array(
					'@type'         => 'Offer',
					'name'          => $r[0] . ( $r[1] ? ' — ' . $r[1] : '' ),
					'priceCurrency' => 'RON',
					'price'         => str_replace( ',', '.', $m[1] ),
					'description'   => $r[2],
				);
			}
		}
		if ( $offers ) {
			$data['offers'] = $offers;
		}
	}
	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
}, 29 );

/**
 * FAQ ca date structurate pe paginile de servicii și pe prima pagină.
 */
add_action( 'wp_head', function () {
	$faq = null;
	if ( is_front_page() ) {
		$faq = p3d_home_faq();
	} elseif ( is_page( 'preturi' ) ) {
		$faq = p3d_prices_faq();
	} elseif ( is_singular( 'cpt_services' ) ) {
		$s   = p3d_service( get_post_field( 'post_name', get_queried_object_id() ) );
		$faq = $s['faq'] ?? null;
	}
	if ( ! $faq ) {
		return;
	}
	$data = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'FAQPage',
		'mainEntity' => array_map( function ( $q ) {
			return array(
				'@type'          => 'Question',
				'name'           => $q[0],
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $q[1] ),
			);
		}, $faq ),
	);
	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
}, 30 );

/**
 * Pluginurile temei vechi își impun propriile șabloane; pentru servicii folosim mereu șablonul acestei teme.
 */
add_filter( 'template_include', function ( $template ) {
	if ( is_singular( 'cpt_services' ) ) {
		return get_template_directory() . '/single-cpt_services.php';
	}
	return $template;
}, PHP_INT_MAX );

/**
 * Formularul de contact existent (Contact Form 7), dacă există.
 */
function p3d_contact_form() {
	if ( ! shortcode_exists( 'contact-form-7' ) ) {
		return '';
	}
	$forms = get_posts( array( 'post_type' => 'wpcf7_contact_form', 'numberposts' => 1, 'orderby' => 'date', 'order' => 'ASC' ) );
	if ( ! $forms ) {
		return '';
	}
	return do_shortcode( '[contact-form-7 id="' . (int) $forms[0]->ID . '"]' );
}

/**
 * Lungimea rezumatelor din blog.
 */
add_filter( 'excerpt_length', function () { return 24; } );
add_filter( 'excerpt_more', function () { return '…'; } );

/**
 * Pagina „Prețuri” (/preturi/) — o creăm automat o singură dată; conținutul vine din page-preturi.php.
 */
add_action( 'admin_init', function () {
	if ( get_option( 'p3d_page_preturi' ) ) {
		return;
	}
	$page = get_page_by_path( 'preturi' );
	if ( ! $page ) {
		$id = wp_insert_post( array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'Prețuri',
			'post_name'   => 'preturi',
			'post_excerpt' => 'Prețuri orientative pentru service imprimante 3D, printare 3D, proiectare și scanare 3D în București. Toate prețurile includ TVA.',
		) );
		if ( is_wp_error( $id ) || ! $id ) {
			return;
		}
		update_post_meta( $id, 'rank_math_title', 'Prețuri service imprimante 3D, printare și proiectare 3D | Print3D Shop' );
		update_post_meta( $id, 'rank_math_description', 'Prețuri orientative, cu TVA: diagnostic gratuit, calibrare de la 150 lei, printare 3D PLA 1 leu/g + 15 lei/oră, proiectare de la 150 lei/oră, scanare 3D de la 250 lei.' );
	}
	update_option( 'p3d_page_preturi', 1, false );
} );

/**
 * Ghiduri (pagina de articole, categorii, căutare): 9 articole pe pagină — grilă de 3×3.
 */
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() && $q->is_main_query() && ( $q->is_home() || $q->is_category() || $q->is_tag() || $q->is_search() ) && ! ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) ) {
		$q->set( 'posts_per_page', 9 );
	}
} );
