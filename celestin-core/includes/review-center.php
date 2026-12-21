<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Review_Center {
 static function render($story,$d): void {
  if(!current_user_can('manage_options')||!current_user_can('edit_post',$story->ID))return;
  $people=[];foreach(Celestin_Review_App::PEOPLE as $k=>$name)if(!Celestin_Review_App::disabled($k))$people[]=['id'=>$k,'name'=>$name,'full_name'=>Celestin_Review_App::full_name($k),'avatar'=>wp_get_attachment_image_url(absint(Celestin_Review_App::profiles()[$k]??0),'thumbnail')?:''];
  $cfg=['story'=>$story->ID,'title'=>$story->post_title,'people'=>$people,'labels'=>Celestin_Review_Tasks::LABELS,'grades'=>Celestin_Review_Tasks::GRADES,'url'=>admin_url('admin-ajax.php','relative'),'nonce'=>wp_create_nonce('cel_review_send'),'new'=>!empty($_GET['review_new']),'request'=>sanitize_text_field(wp_unslash($_GET['review_request']??'')),'classification'=>Celestin_Review_Tasks::snapshot($story,$d,'categories',0)['text']??''];
  echo '<div id="cel-review-center" data-config="'.esc_attr(wp_json_encode($cfg)).'"></div>';
  $base=plugins_url('assets/',dirname(__DIR__).'/celestin-core.php');
  echo '<link rel="stylesheet" href="'.esc_url($base.'review-center.css?v='.filemtime(dirname(__DIR__).'/assets/review-center.css')).'">';
  echo '<script src="'.esc_url($base.'review-center.js?v='.filemtime(dirname(__DIR__).'/assets/review-center.js')).'"></script>';
 }
}
