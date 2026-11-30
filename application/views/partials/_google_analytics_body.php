<?php
$CI =& get_instance();
$CI->load->model('Google_analytics_model');
$ga = $CI->Google_analytics_model->configuracion();
$gtm_id = (string)($ga['ga_gtm_id'] ?? '');

if (empty($ga['ga_gtm_activo']) || !preg_match('/\AGTM-[A-Z0-9]{4,16}\z/', $gtm_id)) {
    return;
}
?>
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=<?php echo rawurlencode($gtm_id); ?>" height="0" width="0" style="display:none;visibility:hidden" title="Google Tag Manager"></iframe></noscript>
