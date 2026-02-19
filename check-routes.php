<?php
$routes = \Drupal::service('router.route_provider')->getAllRoutes();
foreach ($routes as $name => $route) {
  if (strpos($name, 'voting') !== false) {
    echo $name . ' -> ' . $route->getPath() . "\n";
  }
}

