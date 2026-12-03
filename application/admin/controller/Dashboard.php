<?php

namespace app\admin\controller;

use app\admin\model\Admin;
use app\admin\model\User;
use app\common\controller\Backend;
use app\common\model\Attachment;
use app\service\dashboard_v2\MapV2Service;
use app\service\dashboard_v2\PingL1V2Service;
use app\service\dashboard_v2\PingR1V2Service;
use app\service\dashboard_v3\Top1V3Service;
use app\service\MapTop1Service;
use app\service\PingL1Service;
use app\service\PingL2Service;
use app\service\PingR1Service;
use app\service\ZhuL1Service;
use app\service\ZhuR1Service;
use app\service\ZhuR2Service;
use app\service\ZhuR3Service;
use fast\Date;
use app\service\Top1Service;
use app\service\dashboard_v2\Top1V2Service;

// 右一
use app\service\MapService;
use think\Db;
use app\admin\model\Category as CategoryModel;
use think\Log;

/**
 * 控制台
 *
 * @icon   fa fa-dashboard
 * @remark 用于展示当前系统中的统计数据、统计报表及重要实时数据
 */
class Dashboard extends Backend
{

    protected $noNeedRight = ['index', 'table', 'content'];

    /**
     * 查看
     */
    public function index()
    {
        //当前访问域名
        $domain = request()->domain();
        $this->view->assign('domain', $domain);
        $this->assignconfig('domain', $domain);
        return $this->view->fetch();
    }

    /**
     * 获取筛选条件数据（省份、分类、角色）
     */
    public function table()
    {
        // 获取省份数据
        $province = $this->getProvinces();

        // 获取分类数据
        $category = $this->getAuthorizedCategories();
        $categoryTree = $this->getCategoryTree($category);

        // 获取角色数据
        $role = $this->getAuthorizedRoles();

        return json([
            'province' => $province,
            'category' => $categoryTree,
            'role' => $role
        ]);
    }

    public function content()
    {
        /**
         * 参数名           类型      说明
         * date_type       String   时间类型，取值范围：<br>• day：按日查询<br>• week：按周查询<br>• month：按月查询<br>• year：按年查询
         * date            String   具体日期，格式根据 date_type 而定：<br>• day: YYYY-MM-DD（如：2025-08-16）<br>• week: YYYY-Www（如：2025-W33，表示第33周）<br>• month: YYYY-MM（如：2025-08）<br>• year: YYYY（如：2025）
         * province_code   String   省份名称或编码（可选），用于区域筛选。若不传或为空表示不限省份。
         * category_id     Integer  一级分类 ID，用于筛选商品/内容类别。若不传表示不限一级分类。
         * sub_category_id Integer  二级分类 ID，需配合 category_id 使用。若不传表示不限二级分类。
         * role_id         Integer  用户角色 ID，用于权限或角色维度筛选。可选参数。
         */

        try {
            // 使用新的DashboardService处理业务逻辑
            $dashboardService = new \app\admin\service\DashboardService($this->auth);

            // 获取仪表盘内容数据
            $data = $dashboardService->getDashboardContent($this->request);

            return json($data);
        } catch (\Exception $e) {
            // 错误处理
            Log::error('Dashboard content error: ' . $e->getMessage());

            // 回退到原始方法
            $params = $this->getProcessedParams();
            $data = $this->getDashboardData($params);

            return json($data);
        }
    }

    private function getCategoryTree($category)
    {
        // 第一步: 将查询结果转换为关联数组，便于查找
        $categoriesById = [];
        foreach ($category as $item) {
            $categoriesById[$item['id']] = ['id' => $item['id'], 'pid' => $item['pid'], 'name' => $item['name'], 'children' => []];
        }

        // 第二步: 构建树形结构
        $tree = [];
        foreach ($categoriesById as $categoryId => &$categoryItem) {
            if ($categoryItem['pid'] == 0) { // 如果没有父级，则认为它是顶级类别
                $tree[] = &$categoryItem;
            } else {
                // 否则，添加到其父级的 children 中
                if (isset($categoriesById[$categoryItem['pid']])) {
                    $categoriesById[$categoryItem['pid']]['children'][] = &$categoryItem;
                }
            }
        }
        unset($categoryItem); // 解除引用
        return $tree;
    }

    /**
     * 获取当前管理员有权限的项目ID列表
     */
    private function getAuthorizedProjectIds()
    {
        if ($this->auth->isSuperAdmin()) {
            return [];
        }
        
        return Db::name('admin_project')
            ->where('admin_id', $this->auth->id)
            ->column('project_id');
    }

    /**
     * 获取有权限的分类数据
     */
    private function getAuthorizedCategories()
    {
        if ($this->auth->isSuperAdmin()) {
            return CategoryModel::where('status', 'normal')->field('id,pid,name')->select();
        }
        
        $projectIds = $this->getAuthorizedProjectIds();
        if (empty($projectIds)) {
            return [];
        }
        
        // 获取这些项目对应的主分类和子分类ID
        $categoryIds = Db::name('project')
            ->where('id', 'in', $projectIds)
            ->where('category_id', '>', 0)
            ->column('category_id');
            
        $subCategoryIds = Db::name('project')
            ->where('id', 'in', $projectIds)
            ->where('sub_category_id', '>', 0)
            ->column('sub_category_id');
        
        $allCategoryIds = array_unique(array_merge($categoryIds, $subCategoryIds));
        
        if (empty($allCategoryIds)) {
            return [];
        }
        
        return Db::name('category')
            ->where('id', 'in', $allCategoryIds)
            ->where('status', 'normal')
            ->field('id, pid, name')
            ->select();
    }

    /**
     * 获取有权限的角色数据
     */
    private function getAuthorizedRoles()
    {
        if ($this->auth->isSuperAdmin()) {
            return Db::name('role')->field('id,name')->select();
        }
        
        $projectIds = $this->getAuthorizedProjectIds();
        if (empty($projectIds)) {
            return [];
        }
        
        // 获取这些项目中使用的角色ID
        $roleIds = Db::name('project_collector')
            ->where('project_id', 'in', $projectIds)
            ->where('role_id', '>', 0)
            ->group('role_id')
            ->column('role_id');
        
        if (empty($roleIds)) {
            return [];
        }
        
        return Db::name('role')
            ->where('id', 'in', $roleIds)
            ->field('id, name')
            ->select();
    }



    /**
     * 获取省份数据
     * @return array
     */
    private function getProvinces()
    {
        $query = Db::name('task')->alias('task')
            ->field('province_code AS value, province AS label')
            ->where('province_code', 'NOT NULL')
            ->where('province', 'NOT NULL')
            ->where('province_code', '<>', 0)
            ->where('province', '<>', '')
            ->group('province_code, province')
            ->order('province_code ASC');

        // 非超管添加权限限制
        if ($this->auth->isSuperAdmin() == false) {
            $query->join('admin_project ap', 'task.project_id = ap.project_id')
                ->where('ap.admin_id', $this->auth->id);
        }

        return $query->select();
    }



    private function getDate($params)
    {
        $dateType = $params['date_type'] ?? '';
        $data = $params['date'] ?? '';
        if (empty($dateType) || empty($data)) {
            return [0, 0];
        }

        $timestamp = strtotime($data);
        if ($timestamp === false) {
            return [0, 0];
        }

        switch ($dateType) {
            case 'day':
                $startTime = strtotime('today', $timestamp);
                $endTime = strtotime('tomorrow', $timestamp) - 1;
                break;

            case 'week':
                // 获取本周一的00:00:00
                $startTime = strtotime('this week', $timestamp);
                // 获取下周一的00:00:00然后减1秒
                $endTime = strtotime('next week', $timestamp) - 1;
                break;

            case 'month':
                // 获取本月第一天的00:00:00
                $startTime = strtotime('first day of this month', $timestamp);
                // 获取下个月第一天的00:00:00然后减1秒
                $endTime = strtotime('first day of next month', $timestamp) - 1;
                break;

            case 'year':
                // 获取今年第一天的00:00:00
                $startTime = strtotime('first day of january this year', $timestamp);
                // 获取明年第一天的00:00:00然后减1秒
                $endTime = strtotime('first day of january next year', $timestamp) - 1;
                break;

            default:
                $startTime = 0;
                $endTime = 0;
                break;
        }

        return [$startTime, $endTime];
    }

    /**
     * 总结：“完整回收链条数”：是 “有多少条完整的回收流程走完了并全部上链”
     * 只有当 该链上的所有任务都 is_chain = 1，才算一个“完整上链的链条”
     * 统计的是：有多少条完整的、回收流程成功上链了
     */
    private function pingL1($params)
    {

//        return PingL1Service::getData($params);
        return PingL1V2Service::getData($params);
    }

    /**
     * 总结：“回收数据上链次数”：是 “总共发生了多少次‘上链’这个动作”
     * 统计每个项目中，所有 is_chain = 1 的任务数量（即“上链操作次数”），并计算占比，用于 3D 饼图展示。
     * "回收数据上链次数统计" 的含义是：
     *
     * 核心含义
     * 统计在实际回收业务流程中，完成数据采集并进行区块链记录的操作总次数
     *
     * 具体解释
     * 1. 什么算作一次"上链"
     * 当工作人员完成某个环节的数据采集（如源头采集、中转处理、回收商处理）
     *
     * 并且将该环节的数据成功记录到区块链上（is_chain = 1）
     *
     * 这样的每一次成功操作都算作一次"上链"
     *
     * 2. 统计对象
     * 统计所有 is_chain = 1 的任务记录
     *
     * 每个任务记录代表一次完整的数据上链操作
     *
     * 包括：源头采集上链、中转处理上链、回收商处理上链
     *
     * 3. 业务场景示例
     * 项目A：电子产品回收
     * ├── 任务1：源头采集（张三收集旧手机）→ is_chain=1 ✓
     * ├── 任务2：中转处理（李四分拣检测）→ is_chain=1 ✓
     * ├── 任务3：回收商（王五拆解处理）→ is_chain=1 ✓
     * → 这算3次上链操作
     *
     * 项目B：纸张回收
     * ├── 任务4：源头采集（赵六收集废纸）→ is_chain=1 ✓
     * ├── 任务5：中转处理（钱七打包）→ is_chain=0 ✗（未上链）
     * → 这算1次上链操作
     *
     * 4. 与"回收完整率"的区别
     * 回收完整率：看整个任务链是否100%完成（所有环节都上链）
     *
     * 上链次数：只看发生了多少次上链动作，不管是否完整
     */
    private function pingL2($params)
    {
        return PingL2Service::getData($params);
    }

    /**
     * 右二
     * 上链总重占比统计
     * 每个项目的累计称重占比
     * 显示内容：项目名、累计上链总重量、百分比。
     */
    private function pingR1($params)
    {

//        $trafficWay = PingR1Service::getData($params);
        $trafficWay = PingR1V2Service::getData($params);

        return [
            // 图表标题
            'title' => '上链总重占比统计',

            // 颜色列表（按顺序对应每种交通方式）
            'color' => ['#00ffff', '#00cfff', '#006ced', '#ffe000', '#ffa800', '#ff5b00', '#ff3000'],

            // 核心数据：交通方式名称和数值
            'trafficWay' => $trafficWay,

            // 图例显示的名称列表（legend.data）
            'legendData' => array_column($trafficWay, 'name'),//['火车', '飞机', '客车客车客车客车', '轮渡轮渡轮渡轮渡', '客车客车客车客车'],
        ];
    }

    private function zhuL1($params)
    {
        $result = ZhuL1Service::getChainStatisticsOptimized($params);

        $data = [
            // X轴分类（地区）
            'category' => $result['city'] ?? [],

            // 回收链完成率
            'completion_rate' => $result['completion_rate'] ?? [],

            // 已采集上链数量
            'completed_tasks' => $result['completed_tasks'] ?? [],

            // 待采集上链数量
            'pending_tasks' => $result['pending_tasks'] ?? [],

            // 图表标题
            'title' => '各地区的项目上链次数',
        ];

        return $data;
    }

    private function zhuR1($params)
    {

        $result = ZhuR1Service::getChainWeightStatisticsOptimized($params);

        $category = $result['city'] ?? [];
        $lineData = $result['total_weight'] ?? []; // 累计上链总重量
        $barData = $result['average_line'] ?? [];  // 平均线

        // 构造返回数据
        return [
            'title' => '上链总重量统计',
            'category' => $category,
            'barData' => $barData,
            'lineData' => $lineData,
            'legendData' => ['累计上链总重量', '平均线']
        ];
    }

    private function zhuR2($params)
    {
        $result = ZhuR2Service::getRecycleChainStatistics($params);
        $category = $result['time_periods'];
        $barData = $result['completion_rates'];     // 回收完整率
        $lineData = $result['chain_counts']; // 回收数据上链次数

        return [
            'title' => '回收完整率联合统计趋势图',
            'category' => $category,
            'barData' => $barData,
            'lineData' => $lineData,
        ];
    }

    private function zhuR3($params)
    {
        $result = ZhuR3Service::getChainWeightStatistics($params);
        $data = [
            'category' => $result['time_periods'],
            'barData' => $result['chain_weights'],
            'title' => '上链总重量统计',
        ];
        return $data;
    }

    private function top1($params)
    {

        // 回收完整率
//        $completionScore = Top1Service::getCompletionScore($params);
//        $completionScore = Top1V2Service::getCompletionScore($params);
        list($completionCount, $completionScore) = Top1V3Service::getCompletionScore($params);
        // 回收数据上链次数
//        $chainCount = Top1Service::getChainOperationScore($params);
        list($chainCount, $chainedTasks, $chainedNodes) = Top1V3Service::getChainOperationScore($params);
        // 回收链路采集节点数
//        $chainNodeCount = Top1Service::getCollectionNodeScore($params);
        list($chainNodeCount, $completedNodes) = Top1V3Service::getCollectionNodeScore($params);
        // 完整回收链上链所需时间
//        $chainTime = Top1Service::getChainCompletionTimeScore($params);
        list($chainTimeCount, $chainTimeData) = Top1V3Service::getChainCompletionTimeScore($params);
        // 累计回收重量
//        $totalWeight = Top1Service::getSimpleWeightScore($params);
        list($totalWeightCount, $totalWeightData) = Top1V3Service::getSimpleWeightScore($params);


        return [
            'title' => '分析雷达图',
            'legendData' => [],
            'categories' => ['回收完整率', '回收数据上链次数', '回收链路采集节点数', '完整回收链上链所需时间', '累计回收重量'],
            'indicatorMax' => [$completionCount, $chainCount, $chainNodeCount, $chainTimeCount, $totalWeightCount],
            'indicator' => [
                ['text' => '回收完整率（' . $completionScore . '%）', 'max' => 100],
                ['text' => '回收数据上链次数（' . $chainedTasks . '次）', 'max' => 100],
                ['text' => '回收链路采集节点数（' . $completedNodes . '个）', 'max' => 100],
                ['text' => '完整回收链上链所需时间（' . $chainTimeData . '天）', 'max' => 100],
                ['text' => '累计回收重量（' . $totalWeightData . 'KG）', 'max' => 100],
            ],
            'colors' => ['#4A99FF']
        ];

    }

    private function map($params)
    {
        $mapData = MapV2Service::getProvinceStatsBest($params);

        return [
            'fullMapData' => $mapData['fullMapData'], // 全国数据始终为省份数据
            'currentMapData' => $mapData['currentMapData'], // 当前显示的数据（全国或城市）
            'name' => $mapData['name'],
            'level' => $mapData['level'],
            'cityCode' => $mapData['cityCode'],
        ];
    }

    private function mapTop1($params)
    {
        $mapData = MapTop1Service::getProjectStats($params);
        return $mapData;
    }

    /**
     * 处理请求参数
     * @return array 处理后的参数
     */
    private function getProcessedParams()
    {
        // 入参：日期类型（日、周、月、年），日期，province, category_id, sub_category_id,role_id
        $params = $this->request->only(['date_type', 'date', 'province_code', 'category_id', 'sub_category_id', 'role_id']);
        
        // 处理params的data,转成开始时间和结束时间
        list($startTime, $endTime) = $this->getDate($params);
        $params['start_time'] = $startTime;
        $params['end_time'] = $endTime;
        
        // 添加权限控制参数
        if ($this->auth->isSuperAdmin() == false) {
            $params['admin_id'] = $this->auth->id;
        }
        
        return $params;
    }

    /**
     * 获取仪表盘所有数据
     * @param array $params 请求参数
     * @return array 仪表盘数据
     */
    private function getDashboardData($params)
    {
        $data = [];
        
        // PingL1
        $data['pingL1'] = $this->pingL1($params);
        // PingL2
        $data['pingL2'] = $this->pingL2($params);
        // PingR1
        $data['pingR1'] = $this->pingR1($params);
        // ZhuL1
        $data['zhuL1'] = $this->zhuL1($params);
        // ZhuR1
        $data['zhuR1'] = $this->zhuR1($params);
        // ZhuR2
        $data['zhuR2'] = $this->zhuR2($params);
        // ZhuR3
        $data['zhuR3'] = $this->zhuR3($params);
        // top1
        $data['top1'] = $this->top1($params);
        // map
        $data['map'] = $this->map($params);
        // mapTop1
        $data['mapTop1'] = $this->mapTop1($params);
        
        return $data;
    }

    // 在 Dashboard.php 的 export 方法中添加 Excel 导出功能
    public function export()
    {
        try {
            // 处理请求参数
            $params = $this->getProcessedParams();

            // 获取所有数据
            $data = $this->getDashboardData($params);

            // 导出数据到Excel
            $this->exportToExcel($data);

        } catch (\Exception $e) {
            Log::error('导出Excel失败: ' . $e->getMessage());

            // 清理可能的输出缓冲区
            if (ob_get_level()) {
                ob_clean();
            }

            // 返回JSON格式错误信息
            header('Content-Type: application/json');
            echo json_encode(['error' => '导出失败: ' . $e->getMessage()]);
            exit;
        }
    }


    /**
     * 将数据导出到Excel文件（使用 PhpSpreadsheet）
     */
    private function exportToExcel($data)
    {
        try {
            // 引入 PhpSpreadsheet
            vendor('phpoffice/phpspreadsheet/src/PhpSpreadsheet/Spreadsheet');
            vendor('phpoffice/phpspreadsheet/src/PhpSpreadsheet/IOFactory');

            // 检查类是否存在
            if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet') ||
                !class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
                throw new \Exception('PhpSpreadsheet classes not found');
            }

            // 创建新的 Spreadsheet 对象
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

            // 设置文档属性
            $spreadsheet->getProperties()
                ->setCreator("可视化数据分析系统")
                ->setLastModifiedBy("可视化数据分析系统")
                ->setTitle("数据分析报告")
                ->setSubject("数据分析报告")
                ->setDescription("数据分析报告导出")
                ->setKeywords("数据分析 excel")
                ->setCategory("数据分析报告");

            // 设置默认字体
            $spreadsheet->getDefaultStyle()->getFont()->setName('微软雅黑')->setSize(12);

            // 创建各个工作表
            $this->createPingL1SheetWithSpreadsheet($spreadsheet, isset($data['pingL1']) ? $data['pingL1'] : array(), 0);
            $this->createPingL2SheetWithSpreadsheet($spreadsheet, isset($data['pingL2']) ? $data['pingL2'] : array(), 1);
            $this->createPingR1SheetWithSpreadsheet($spreadsheet, isset($data['pingR1']) ? $data['pingR1'] : array(), 2);
            $this->createZhuL1SheetWithSpreadsheet($spreadsheet, isset($data['zhuL1']) ? $data['zhuL1'] : array(), 3);
            $this->createZhuR1SheetWithSpreadsheet($spreadsheet, isset($data['zhuR1']) ? $data['zhuR1'] : array(), 4);
            $this->createZhuR2SheetWithSpreadsheet($spreadsheet, isset($data['zhuR2']) ? $data['zhuR2'] : array(), 5);
            $this->createZhuR3SheetWithSpreadsheet($spreadsheet, isset($data['zhuR3']) ? $data['zhuR3'] : array(), 6);
            $this->createTop1SheetWithSpreadsheet($spreadsheet, isset($data['top1']) ? $data['top1'] : array(), 7);
            $this->createMapTop1SheetWithSpreadsheet($spreadsheet, isset($data['mapTop1']) ? $data['mapTop1'] : array(), 8);

            // 设置第一个工作表为活动工作表
            $spreadsheet->setActiveSheetIndex(0);

            // 关键修改：确保在输出前清理所有输出缓冲区
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            // 设置正确的响应头以触发下载
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="数据分析报告.xlsx"');
            header('Cache-Control: max-age=0');

            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');

            // 使用内存流避免临时文件
            $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');

            // 直接输出到浏览器
            $writer->save('php://output');

            // 确保脚本终止
            exit;

        } catch (\Exception $e) {
            \think\Log::error('导出Excel失败: ' . $e->getMessage());
            throw $e;
        }
    }


// 以下是使用 PhpSpreadsheet 的工作表创建方法
    private function createPingL1SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        if ($sheetIndex > 0) {
            $spreadsheet->createSheet($sheetIndex);
        }

        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('完整回收链条数');

        // 设置表头
        $activeSheet->setCellValue('A1', '项目名称')
            ->setCellValue('B1', '完整链条数')
            ->setCellValue('C1', '占比');

        // 设置表头样式
        $activeSheet->getStyle('A1:C1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:C1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $row = 2;
        if (!empty($data['trafficWay']) && is_array($data['trafficWay'])) {
            foreach ($data['trafficWay'] as $item) {
                if (is_array($item) && isset($item['name']) && isset($item['value'])) {
                    $activeSheet->setCellValue('A' . $row, $item['name'])
                        ->setCellValue('B' . $row, $item['value']);
                    $row++;
                }
            }
        }

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
        $activeSheet->getColumnDimension('C')->setWidth(30);
    }

    private function createPingL2SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        $spreadsheet->createSheet($sheetIndex);
        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('回收数据上链次数');

        // 设置表头
        $activeSheet->setCellValue('A1', '项目名称')
            ->setCellValue('B1', '上链次数');

        // 设置表头样式
        $activeSheet->getStyle('A1:B1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:B1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $row = 2;
        if (!empty($data['trafficWay']) && is_array($data['trafficWay'])) {
            foreach ($data['trafficWay'] as $item) {
                if (is_array($item) && isset($item['name']) && isset($item['value'])) {
                    $activeSheet->setCellValue('A' . $row, $item['name'])
                        ->setCellValue('B' . $row, $item['value']);
                    $row++;
                }
            }
        }

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
    }

    private function createPingR1SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        $spreadsheet->createSheet($sheetIndex);
        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('上链总重占比统计');

        // 设置表头
        $activeSheet->setCellValue('A1', '项目名称')
            ->setCellValue('B1', '占比(%)');

        // 设置表头样式
        $activeSheet->getStyle('A1:B1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:B1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $row = 2;
        if (!empty($data['trafficWay']) && is_array($data['trafficWay'])) {
            foreach ($data['trafficWay'] as $item) {
                if (is_array($item) && isset($item['name']) && isset($item['value'])) {
                    $activeSheet->setCellValue('A' . $row, $item['name'])
                        ->setCellValue('B' . $row, $item['value']);
                    $row++;
                }
            }
        }

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
    }

    private function createZhuL1SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        $spreadsheet->createSheet($sheetIndex);
        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('各地区项目上链次数');

        // 设置表头
        $activeSheet->setCellValue('A1', '城市')
            ->setCellValue('B1', '回收链完成率')
            ->setCellValue('C1', '已采集上链数量')
            ->setCellValue('D1', '待采集上链数量');

        // 设置表头样式
        $activeSheet->getStyle('A1:D1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:D1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $row = 2;
        if (!empty($data['city']) && is_array($data['city'])) {
            for ($i = 0; $i < count($data['city']); $i++) {
                $activeSheet->setCellValue('A' . $row, isset($data['city'][$i]) ? $data['city'][$i] : '')
                    ->setCellValue('B' . $row, isset($data['completion_rate'][$i]) ? $data['completion_rate'][$i] : 0)
                    ->setCellValue('C' . $row, isset($data['completed_tasks'][$i]) ? $data['completed_tasks'][$i] : 0)
                    ->setCellValue('D' . $row, isset($data['pending_tasks'][$i]) ? $data['pending_tasks'][$i] : 0);
                $row++;
            }
        }

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
        $activeSheet->getColumnDimension('C')->setWidth(30);
        $activeSheet->getColumnDimension('D')->setWidth(30);
    }

    private function createZhuR1SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        $spreadsheet->createSheet($sheetIndex);
        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('上链总重量统计');

        // 设置表头
        $activeSheet->setCellValue('A1', '城市')
            ->setCellValue('B1', '累计上链总重量')
            ->setCellValue('C1', '平均线');

        // 设置表头样式
        $activeSheet->getStyle('A1:C1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:C1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $row = 2;
        if (!empty($data['city']) && is_array($data['city'])) {
            for ($i = 0; $i < count($data['city']); $i++) {
                $activeSheet->setCellValue('A' . $row, isset($data['city'][$i]) ? $data['city'][$i] : '')
                    ->setCellValue('B' . $row, isset($data['total_weight'][$i]) ? $data['total_weight'][$i] : 0)
                    ->setCellValue('C' . $row, isset($data['average_line'][$i]) ? $data['average_line'][$i] : 0);
                $row++;
            }
        }

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
        $activeSheet->getColumnDimension('C')->setWidth(30);
    }

    private function createZhuR2SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        $spreadsheet->createSheet($sheetIndex);
        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('回收完整率联合统计');

        // 设置表头
        $activeSheet->setCellValue('A1', '时间周期')
            ->setCellValue('B1', '回收完整率(%)')
            ->setCellValue('C1', '回收数据上链次数');

        // 设置表头样式
        $activeSheet->getStyle('A1:C1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:C1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $row = 2;
        if (!empty($data['category']) && is_array($data['category'])) {
            for ($i = 0; $i < count($data['category']); $i++) {
                $activeSheet->setCellValue('A' . $row, isset($data['category'][$i]) ? $data['category'][$i] : '')
                    ->setCellValue('B' . $row, isset($data['barData'][$i]) ? $data['barData'][$i] : 0)
                    ->setCellValue('C' . $row, isset($data['lineData'][$i]) ? $data['lineData'][$i] : 0);
                $row++;
            }
        }

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
        $activeSheet->getColumnDimension('C')->setWidth(30);
    }

    private function createZhuR3SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        $spreadsheet->createSheet($sheetIndex);
        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('上链总重量统计趋势');

        // 设置表头
        $activeSheet->setCellValue('A1', '时间周期')
            ->setCellValue('B1', '上链总重量');

        // 设置表头样式
        $activeSheet->getStyle('A1:B1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:B1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $row = 2;
        if (!empty($data['category']) && is_array($data['category'])) {
            for ($i = 0; $i < count($data['category']); $i++) {
                $activeSheet->setCellValue('A' . $row, isset($data['category'][$i]) ? $data['category'][$i] : '')
                    ->setCellValue('B' . $row, isset($data['barData'][$i]) ? $data['barData'][$i] : 0);
                $row++;
            }
        }

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
    }

    private function createTop1SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        $spreadsheet->createSheet($sheetIndex);
        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('分析雷达图');

        // 设置表头
        $activeSheet->setCellValue('A1', '指标')
            ->setCellValue('B1', '得分')
            ->setCellValue('C1', '指标说明');

        // 设置表头样式
        $activeSheet->getStyle('A1:C1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:C1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $row = 2;
        if (!empty($data['categories']) && is_array($data['categories']) &&
            !empty($data['indicatorMax']) && is_array($data['indicatorMax'])) {
            for ($i = 0; $i < min(count($data['categories']), count($data['indicatorMax'])); $i++) {
                $indicatorText = '';
                if (!empty($data['indicator'][$i]['text'])) {
                    $indicatorText = $data['indicator'][$i]['text'];
                }

                $activeSheet->setCellValue('A' . $row, isset($data['categories'][$i]) ? $data['categories'][$i] : '')
                    ->setCellValue('B' . $row, isset($data['indicatorMax'][$i]) ? $data['indicatorMax'][$i] : 0)
                    ->setCellValue('C' . $row, $indicatorText);
                $row++;
            }
        }

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
        $activeSheet->getColumnDimension('C')->setWidth(30);
    }

    private function createMapTop1SheetWithSpreadsheet($spreadsheet, $data, $sheetIndex)
    {
        $spreadsheet->createSheet($sheetIndex);
        $spreadsheet->setActiveSheetIndex($sheetIndex);
        $activeSheet = $spreadsheet->getActiveSheet();
        $activeSheet->setTitle('地图顶部统计');

        // 设置表头
        $activeSheet->setCellValue('A1', '指标')
            ->setCellValue('B1', '数值');

        // 设置表头样式
        $activeSheet->getStyle('A1:B1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:B1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');

        // 填充数据
        $activeSheet->setCellValue('A2', '回收数据累计上链次数')
            ->setCellValue('B2', isset($data['blockchain_count']) ? $data['blockchain_count'] : 0);
        $activeSheet->setCellValue('A3', '完整回收链上链次数')
            ->setCellValue('B3', isset($data['complete_chain_count']) ? $data['complete_chain_count'] : 0);
        $activeSheet->setCellValue('A4', '回收产品累计上链重量')
            ->setCellValue('B4', isset($data['total_weight']) ? $data['total_weight'] : 0);
        $activeSheet->setCellValue('A5', '整体回收链完整率占比')
            ->setCellValue('B5', isset($data['completion_rate']) ? $data['completion_rate'] : 0);

        // 自动调整列宽
        $activeSheet->getColumnDimension('A')->setWidth(30);
        $activeSheet->getColumnDimension('B')->setWidth(30);
    }


}
