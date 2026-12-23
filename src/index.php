<?php
require_once 'config/config.php';
session_start();
require_once 'includes/auth_validate.php';

getCsrfToken();
$flashMessages = consumeFlashMessages();
releaseSessionLock();

$db = getDbInstance();

$isSuper = ($_SESSION['type'] === 'super');
$ownerId = (int)$_SESSION['user_id'];

//Get Dynamic qr code count and total scan in a single query
if (!$isSuper) {
    $db->where('id_owner', $ownerId);
}
$dynamicStats = $db->getOne("dynamic_qrcodes", "COUNT(*) AS total_dynamic, SUM(scan) AS numScan");
$numQrcode_dynamic = (int)($dynamicStats['total_dynamic'] ?? 0);
$numScan = ['numScan' => $dynamicStats['numScan'] ?? null];

//Get Static qr code rows
if (!$isSuper) {
    $db->where('id_owner', $ownerId);
}
$numQrcode_static = (int)$db->getValue("static_qrcodes", "count(*)");

$total = $numQrcode_dynamic + $numQrcode_static;

                                                /* CREATED CHART & SCAN CHART */
// Compute the 7-day date labels and query bounds once from a single timestamp to avoid midnight rollover drift
$now = time();
$baseYear = (int)date('Y', $now);
$baseMonth = (int)date('m', $now);
$baseDay = (int)date('d', $now);
$chartDates = [];
for ($offset = 6; $offset >= 0; $offset--) {
    $chartDates[] = date('Y-m-d', mktime(0, 0, 0, $baseMonth, $baseDay - $offset, $baseYear));
}
$sixDaysAgo = $chartDates[0];
$tomorrow = date('Y-m-d', mktime(0, 0, 0, $baseMonth, $baseDay + 1, $baseYear));
$rangeStart = $sixDaysAgo . ' 00:00:00';
$rangeEnd = $tomorrow . ' 00:00:00';

//Get the number of DYNAMIC qr codes created in the last 7 days and their total scans (aggregated in SQL)
$dynamicTable = DATABASE_PREFIX . 'dynamic_qrcodes';
$dynamicSql = "SELECT DATE(`created_at`) AS `day`, COUNT(*) AS `created_count`, COALESCE(SUM(`scan`), 0) AS `scan_sum` "
    . "FROM `{$dynamicTable}` "
    . "WHERE `created_at` >= ? AND `created_at` < ?";
$dynamicParams = [$rangeStart, $rangeEnd];
if (!$isSuper) {
    $dynamicSql .= " AND `id_owner` = ?";
    $dynamicParams[] = $ownerId;
}
$dynamicSql .= " GROUP BY DATE(`created_at`)";
$createdQrcode_dynamic = $db->rawQuery($dynamicSql, $dynamicParams);

$dynamicByDay = array_fill_keys($chartDates, 0);
$scanByDay = array_fill_keys($chartDates, 0);
if (is_array($createdQrcode_dynamic)) {
    foreach ($createdQrcode_dynamic as $row) {
        $day = $row['day'] ?? '';
        if (isset($dynamicByDay[$day])) {
            $dynamicByDay[$day] = (int)$row['created_count'];
            $scanByDay[$day] = (int)$row['scan_sum'];
        }
    }
}

$dynamic_sixday   = $dynamicByDay[$chartDates[0]];
$dynamic_fiveday  = $dynamicByDay[$chartDates[1]];
$dynamic_fourday  = $dynamicByDay[$chartDates[2]];
$dynamic_threeday = $dynamicByDay[$chartDates[3]];
$dynamic_twoday   = $dynamicByDay[$chartDates[4]];
$dynamic_oneday   = $dynamicByDay[$chartDates[5]];
$dynamic_today    = $dynamicByDay[$chartDates[6]];

$scan_sixday   = $scanByDay[$chartDates[0]];
$scan_fiveday  = $scanByDay[$chartDates[1]];
$scan_fourday  = $scanByDay[$chartDates[2]];
$scan_threeday = $scanByDay[$chartDates[3]];
$scan_twoday   = $scanByDay[$chartDates[4]];
$scan_oneday   = $scanByDay[$chartDates[5]];
$scan_today    = $scanByDay[$chartDates[6]];

//Get the number of STATIC qr codes created in the last 7 days (aggregated in SQL)
$staticTable = DATABASE_PREFIX . 'static_qrcodes';
$staticSql = "SELECT DATE(`created_at`) AS `day`, COUNT(*) AS `created_count` "
    . "FROM `{$staticTable}` "
    . "WHERE `created_at` >= ? AND `created_at` < ?";
$staticParams = [$rangeStart, $rangeEnd];
if (!$isSuper) {
    $staticSql .= " AND `id_owner` = ?";
    $staticParams[] = $ownerId;
}
$staticSql .= " GROUP BY DATE(`created_at`)";
$createdQrcode_static = $db->rawQuery($staticSql, $staticParams);

$staticByDay = array_fill_keys($chartDates, 0);
if (is_array($createdQrcode_static)) {
    foreach ($createdQrcode_static as $row) {
        $day = $row['day'] ?? '';
        if (isset($staticByDay[$day])) {
            $staticByDay[$day] = (int)$row['created_count'];
        }
    }
}
$static_sixday   = $staticByDay[$chartDates[0]];
$static_fiveday  = $staticByDay[$chartDates[1]];
$static_fourday  = $staticByDay[$chartDates[2]];
$static_threeday = $staticByDay[$chartDates[3]];
$static_twoday   = $staticByDay[$chartDates[4]];
$static_oneday   = $staticByDay[$chartDates[5]];
$static_today    = $staticByDay[$chartDates[6]];

$pageTitle = 'Dashboard';
$pageAssets = ['extra-components'];
$chart_days = [];
foreach ($chartDates as $chartDate) {
    $chart_days[] = [
        'date' => $chartDate,
        'dynamic' => (int)$dynamicByDay[$chartDate],
        'static' => (int)$staticByDay[$chartDate],
        'scans' => (int)$scanByDay[$chartDate],
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
    <head>
    <?php include './includes/head.php'; ?>
    </head>
    
    <body class="hold-transition sidebar-mini layout-fixed layout-navbar-fixed layout-footer-fixed">
        <div class="wrapper">
            <!-- Navbar -->
            <?php include './includes/navbar.php'; ?>
            <!-- /.navbar -->

            <!-- Main Sidebar Container -->
            <?php include './includes/sidebar.php'; ?>
            <!-- /.Main Sidebar Container -->

            <!-- Content Wrapper. Contains page content -->
            <main id="main-content" class="content-wrapper" tabindex="-1">
                <!-- Content Header (Page header) -->
                <div class="content-header">
                    <div class="container-fluid">
                        <div class="row mb-2">
                            <div class="col-sm-6">
                                <h1 class="m-0 text-dark">Dashboard</h1>
                            </div><!-- /.col -->
                        </div><!-- /.row -->
                    </div><!-- /.container-fluid -->
                </div><!-- /.content-header -->
                
                <!-- Flash message-->
                <?php include BASE_PATH . '/includes/flash_messages.php'; ?>
                <!-- /.Flash message-->

                <!-- Main content -->
                <section class="content">
                    <div class="container-fluid">
                        <!-- Info boxes -->
                            <div class="row">
                                
                                <div class="col-12 col-sm-6 col-md-3">
                                    <div class="info-box mb-3 bg-warning">
                                        <span class="info-box-icon"><i class="fa fa-qrcode"></i></span>

                                        <div class="info-box-content">
                                            <span class="info-box-text">Total qr codes</span>
                                            <span class="info-box-number"><?php echo $total; ?></span>
                                        </div><!-- /.info-box-content -->
                                    </div>
                                </div><!-- /.col -->
                                    
                                <div class="col-12 col-sm-6 col-md-3">
                                    <div class="info-box mb-3 bg-success">
                                        <span class="info-box-icon"><i class="fa fa-qrcode"></i></span>

                                        <div class="info-box-content">
                                            <span class="info-box-text">Dynamic Qr codes</span>
                                            <span class="info-box-number"><?php echo $numQrcode_dynamic; ?></span>
                                        </div><!-- /.info-box-content -->
                                    </div>
                                </div><!-- /.col -->

                                <!-- fix for small devices only -->
                                <div class="clearfix hidden-md-up"></div>

                                <div class="col-12 col-sm-6 col-md-3">
                                    <div class="info-box mb-3 bg-danger">
                                        <span class="info-box-icon"><i class="fa fa-qrcode"></i></span>

                                        <div class="info-box-content">
                                            <span class="info-box-text">Static QR codes</span>
                                            <span class="info-box-number"><?php echo $numQrcode_static; ?></span>
                                        </div><!-- /.info-box-content -->

                                    </div>
                                </div><!-- /.col -->
                                    
                                <div class="col-12 col-sm-6 col-md-3">
                                    <div class="info-box mb-3 bg-info">
                                        <span class="info-box-icon"><i class="fas fa-chart-line"></i></span>

                                        <div class="info-box-content">
                                            <span class="info-box-text">Total Scans</span>
                                            <span class="info-box-number"><?php echo $numScan["numScan"]; ?></span>
                                        </div><!-- /.info-box-content -->
                                    </div>
                                </div><!-- /.col -->
                            </div><!-- /.row -->

                        <div class="row">
                                
                            <div class="col-md-6">
                                <!-- Created chart -->
                                <div class="card card-primary">
                                    <div class="card-header">
                                        <h2 class="card-title">Qr codes created in the last week</h2>

                                        <div class="card-tools">
                                            <button type="button" class="btn btn-tool" data-card-widget="collapse" aria-label="Collapse QR codes created in the last week card" aria-expanded="true"><i class="fas fa-minus" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="btn btn-tool" data-card-widget="remove" aria-label="Remove QR codes created in the last week card"><i class="fas fa-times" aria-hidden="true"></i></button>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="d-flex">
                                            <p class="d-flex flex-column">
                                                <span class="text-bold text-lg"><?php echo $dynamic_today + $dynamic_oneday + $dynamic_twoday + $dynamic_threeday + $dynamic_fourday + $dynamic_fiveday + $dynamic_sixday + $static_today + $static_oneday + $static_twoday + $static_threeday + $static_fourday + $static_fiveday + $static_sixday?></span>
                                                <span>Total qr code created</span>
                                            </p>
                                        </div>

                                        <div class="position-relative mb-4">
                                            <div class="chartjs-size-monitor">
                                                <div class="chartjs-size-monitor-expand">
                                                    <div class=""></div>
                                                </div>
                                                <div class="chartjs-size-monitor-shrink">
                                                    <div class=""></div>
                                                </div>
                                            </div>
                    
                                            <canvas id="created-chart" role="img" aria-label="Line chart of dynamic and static QR codes created in the last 7 days" aria-describedby="created-chart-table" height="400" width="958" class="chartjs-render-monitor" style="display: block; height: 200px; width: 479px;"></canvas>
                                            <div class="sr-only">
                                                <table id="created-chart-table">
                                                    <caption>QR codes created in the last 7 days</caption>
                                                    <thead>
                                                        <tr>
                                                            <th scope="col">Date</th>
                                                            <th scope="col">Dynamic QR codes</th>
                                                            <th scope="col">Static QR codes</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($chart_days as $day): ?>
                                                        <tr>
                                                            <th scope="row"><?php echo htmlspecialchars($day['date'], ENT_QUOTES, 'UTF-8'); ?></th>
                                                            <td><?php echo (int)$day['dynamic']; ?></td>
                                                            <td><?php echo (int)$day['static']; ?></td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <div class="d-flex flex-row justify-content-end">
                                            <span class="mr-2">
                                                <i class="fas fa-square text-primary"></i> Dynamic
                                            </span>

                                            <span>
                                                <i class="fas fa-square text-gray"></i> Static
                                            </span>
                                        </div>
                                    </div><!-- /.card-body -->
                                </div><!-- /.card -->
                            </div><!-- /.col (LEFT) -->

                            <div class="col-md-6">
                                <section class="connectedSortable">
                                    <div class="card bg-gradient-info">
                                        <div class="card-header border-0">
                                            <h2 class="card-title">
                                                <i class="fas fa-th mr-1" aria-hidden="true"></i>
                                                Scan Graph
                                            </h2>

                                            <div class="card-tools">
                                                <button type="button" class="btn bg-info btn-sm" data-card-widget="collapse" aria-label="Collapse Scan Graph card" aria-expanded="true">
                                                    <i class="fas fa-minus" aria-hidden="true"></i>
                                                </button>
                                                <button type="button" class="btn bg-info btn-sm" data-card-widget="remove" aria-label="Remove Scan Graph card">
                                                    <i class="fas fa-times" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <div class="card-body">
                                            <canvas class="chart" id="scan-chart" role="img" aria-label="Line chart of QR code scans in the last 7 days" aria-describedby="scan-chart-table" style="min-height: 313px; height: 250px; max-height: 250px; max-width: 100%;"></canvas>
                                            <div class="sr-only">
                                                <table id="scan-chart-table">
                                                    <caption>QR code scans in the last 7 days</caption>
                                                    <thead>
                                                        <tr>
                                                            <th scope="col">Date</th>
                                                            <th scope="col">Scans</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($chart_days as $day): ?>
                                                        <tr>
                                                            <th scope="row"><?php echo htmlspecialchars($day['date'], ENT_QUOTES, 'UTF-8'); ?></th>
                                                            <td><?php echo (int)$day['scans']; ?></td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </section>
                            </div><!-- /.col (RIGHT) -->
                        </div><!-- /.row -->
                        
                    </div><!--/. container-fluid -->
                </section><!-- /.content -->
            </main><!-- /.content-wrapper -->
        

        <!-- Footer and scripts -->
        <?php include './includes/footer.php'; ?>
        <!-- ChartJS -->
        <script src="plugins/chart.js/Chart.min.js?v=<?php echo urlencode($appVersionInfo['tag'] ?? '2.3.0'); ?>"></script>
        <!-- Created Qr code Chart script -->
        <script nonce="<?php echo cspNonce(); ?>">
        $(function () {
  'use strict'

  function getThemeColors() {
    if (typeof window.getChartThemeColors === 'function') {
      return window.getChartThemeColors()
    }
    var isDark = document.body && document.body.classList.contains('dark-mode')
    return {
      createdTicks: isDark ? '#e9ecef' : '#495057',
      createdDynamic: isDark ? '#66b2ff' : '#0062cc',
      createdStatic: isDark ? '#c2c9d1' : '#596068',
      createdGrid: isDark ? 'rgba(255, 255, 255, 0.15)' : 'rgba(0, 0, 0, 0.2)'
    }
  }

  var chartColors = getThemeColors()

  var ticksStyle = {
    fontColor: chartColors.createdTicks,
    fontStyle: 'bold'
  }

  var mode      = 'index'
  var intersect = true

  var $createdChart = $('#created-chart')
  var createdChart  = new Chart($createdChart, {
    data   : {
      labels  : <?php echo json_encode(array_column($chart_days, 'date')); ?>,
      datasets: [{
        type                : 'line',
        data                : <?php echo json_encode(array_column($chart_days, 'dynamic')); ?>,
        backgroundColor     : 'transparent',
        borderColor         : chartColors.createdDynamic,
        pointBorderColor    : chartColors.createdDynamic,
        pointBackgroundColor: chartColors.createdDynamic,
        fill                : false
      },
        {
          type                : 'line',
          data                : <?php echo json_encode(array_column($chart_days, 'static')); ?>,
          backgroundColor     : 'transparent',
          borderColor         : chartColors.createdStatic,
          borderDash          : [6, 4],
          pointBorderColor    : chartColors.createdStatic,
          pointBackgroundColor: chartColors.createdStatic,
          fill                : false
        }]
    },
    options: {
      maintainAspectRatio: false,
      tooltips           : {
        mode     : mode,
        intersect: intersect
      },
      hover              : {
        mode     : mode,
        intersect: intersect
      },
      legend             : {
        display: false
      },
      scales             : {
        yAxes: [{
          // display: false,
          gridLines: {
            display      : true,
            lineWidth    : '4px',
            color        : chartColors.createdGrid,
            zeroLineColor: 'transparent'
          },
          ticks    : $.extend({
            beginAtZero : true,
            suggestedMax: 10
          }, ticksStyle)
        }],
        xAxes: [{
          display  : true,
          gridLines: {
            display: false
          },
          ticks    : $.extend({}, ticksStyle)
        }]
      }
    }
  })

  document.addEventListener('theme:changed', function () {
    var colors = getThemeColors()
    createdChart.data.datasets[0].borderColor = colors.createdDynamic
    createdChart.data.datasets[0].pointBorderColor = colors.createdDynamic
    createdChart.data.datasets[0].pointBackgroundColor = colors.createdDynamic
    createdChart.data.datasets[1].borderColor = colors.createdStatic
    createdChart.data.datasets[1].pointBorderColor = colors.createdStatic
    createdChart.data.datasets[1].pointBackgroundColor = colors.createdStatic
    createdChart.options.scales.yAxes[0].ticks.fontColor = colors.createdTicks
    createdChart.options.scales.yAxes[0].gridLines.color = colors.createdGrid
    createdChart.options.scales.xAxes[0].ticks.fontColor = colors.createdTicks
    createdChart.update()
  })
})
        </script>
        <!-- /.Created Chart script -->
        <!-- Scan Chart -->
        <script nonce="<?php echo cspNonce(); ?>">
            /*
 * Author: Abdullah A Almsaeed
 * Date: 4 Jan 2014
 **/

$(function () {

  'use strict'
  /* Chart.js Charts */
  // Sales graph chart
  var salesGraphChartCanvas = $('#scan-chart').get(0).getContext('2d');
  //$('#revenue-chart').get(0).getContext('2d');

  function getScanThemeColors() {
    if (typeof window.getChartThemeColors === 'function') {
      return window.getChartThemeColors();
    }
    return {
      scanLine: '#ffffff',
      scanTicks: '#ffffff',
      scanGrid: 'rgba(255, 255, 255, 0.35)'
    };
  }

  var scanColors = getScanThemeColors();

  var salesGraphChartData = {
    labels  : <?php echo json_encode(array_column($chart_days, 'date')); ?>,
    datasets: [
      {
        label               : 'Scan',
        fill                : false,
        borderWidth         : 2,
        lineTension         : 0,
        spanGaps : true,
        borderColor         : scanColors.scanLine,
        pointRadius         : 3,
        pointHoverRadius    : 7,
        pointColor          : scanColors.scanLine,
        pointBorderColor    : scanColors.scanLine,
        pointBackgroundColor: scanColors.scanLine,
        data                : <?php echo json_encode(array_column($chart_days, 'scans')); ?>,
      }
    ]
  }

  var salesGraphChartOptions = {
    maintainAspectRatio : false,
    responsive : true,
    legend: {
      display: false,
    },
    scales: {
      xAxes: [{
        ticks : {
          fontColor: scanColors.scanTicks,
        },
        gridLines : {
          display : false,
          color: scanColors.scanGrid,
          drawBorder: false,
        }
      }],
      yAxes: [{
        ticks : {
          stepSize: 2,
          fontColor: scanColors.scanTicks,
          suggestedMax: 30,
        },
        gridLines : {
          display : true,
          color: scanColors.scanGrid,
          drawBorder: false,
        }
      }]
    }
  }

  // This will get the first returned node in the jQuery collection.
  var salesGraphChart = new Chart(salesGraphChartCanvas, { 
      type: 'line', 
      data: salesGraphChartData, 
      options: salesGraphChartOptions
    }
  )

  document.addEventListener('theme:changed', function () {
    var colors = getScanThemeColors();
    salesGraphChart.data.datasets[0].borderColor = colors.scanLine;
    salesGraphChart.data.datasets[0].pointColor = colors.scanLine;
    salesGraphChart.data.datasets[0].pointBorderColor = colors.scanLine;
    salesGraphChart.data.datasets[0].pointBackgroundColor = colors.scanLine;
    salesGraphChart.options.scales.xAxes[0].ticks.fontColor = colors.scanTicks;
    salesGraphChart.options.scales.xAxes[0].gridLines.color = colors.scanGrid;
    salesGraphChart.options.scales.yAxes[0].ticks.fontColor = colors.scanTicks;
    salesGraphChart.options.scales.yAxes[0].gridLines.color = colors.scanGrid;
    salesGraphChart.update();
  });

})
        </script>
        <!-- /. Scan Chart -->
        <!-- /.Footer and scripts -->
    </body>
</html>
