<?php

namespace app\admin\service;

use think\Log;

/**
 * Excel导出服务类
 * 处理所有Excel导出相关的业务逻辑
 */
class ExportService
{
    private $spreadsheet;
    private $data;
    
    /**
     * 导出数据到Excel
     */
    public function exportToExcel($data, $filename = '数据分析报告.xlsx')
    {
        try {
            $this->data = $data;
            
            // 引入PhpSpreadsheet
            $this->loadPhpSpreadsheet();
            
            // 创建电子表格
            $this->createSpreadsheet();
            
            // 设置文档属性
            $this->setDocumentProperties();
            
            // 创建工作表
            $this->createWorksheets();
            
            // 输出Excel文件
            $this->outputExcel($filename);
            
        } catch (\Exception $e) {
            Log::error('导出Excel失败: ' . $e->getMessage());
            throw new \Exception('导出失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 加载PhpSpreadsheet库
     */
    private function loadPhpSpreadsheet()
    {
        vendor('phpoffice/phpspreadsheet/src/PhpSpreadsheet/Spreadsheet');
        vendor('phpoffice/phpspreadsheet/src/PhpSpreadsheet/IOFactory');
        
        if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet') ||
            !class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
            throw new \Exception('PhpSpreadsheet类库未找到');
        }
    }
    
    /**
     * 创建电子表格对象
     */
    private function createSpreadsheet()
    {
        $this->spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    }
    
    /**
     * 设置文档属性
     */
    private function setDocumentProperties()
    {
        $this->spreadsheet->getProperties()
            ->setCreator("可视化数据分析系统")
            ->setLastModifiedBy("可视化数据分析系统")
            ->setTitle("数据分析报告")
            ->setSubject("数据分析报告")
            ->setDescription("数据分析报告导出")
            ->setKeywords("数据分析 excel")
            ->setCategory("数据分析报告");
        
        // 设置默认字体
        $this->spreadsheet->getDefaultStyle()->getFont()->setName('微软雅黑')->setSize(12);
    }
    
    /**
     * 创建工作表
     */
    private function createWorksheets()
    {
        $worksheets = [
            ['title' => '完整回收链条数', 'data' => $this->data['pingL1'] ?? [], 'creator' => 'createPingL1Sheet'],
            ['title' => '回收数据上链次数', 'data' => $this->data['pingL2'] ?? [], 'creator' => 'createPingL2Sheet'],
            ['title' => '上链总重占比统计', 'data' => $this->data['pingR1'] ?? [], 'creator' => 'createPingR1Sheet'],
            ['title' => '各地区项目上链次数', 'data' => $this->data['zhuL1'] ?? [], 'creator' => 'createZhuL1Sheet'],
            ['title' => '上链总重量统计', 'data' => $this->data['zhuR1'] ?? [], 'creator' => 'createZhuR1Sheet'],
            ['title' => '回收完整率联合统计', 'data' => $this->data['zhuR2'] ?? [], 'creator' => 'createZhuR2Sheet'],
            ['title' => '上链总重量统计趋势', 'data' => $this->data['zhuR3'] ?? [], 'creator' => 'createZhuR3Sheet'],
            ['title' => '分析雷达图', 'data' => $this->data['top1'] ?? [], 'creator' => 'createTop1Sheet'],
            ['title' => '地图顶部统计', 'data' => $this->data['mapTop1'] ?? [], 'creator' => 'createMapTop1Sheet'],
        ];
        
        foreach ($worksheets as $index => $worksheet) {
            if ($index > 0) {
                $this->spreadsheet->createSheet($index);
            }
            $this->spreadsheet->setActiveSheetIndex($index);
            $this->spreadsheet->getActiveSheet()->setTitle($worksheet['title']);
            $this->$worksheet['creator']($worksheet['data']);
        }
        
        // 设置第一个工作表为活动工作表
        $this->spreadsheet->setActiveSheetIndex(0);
    }
    
    /**
     * 创建完整回收链条数工作表
     */
    private function createPingL1Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        // 设置表头
        $headers = ['项目名称', '完整链条数', '占比'];
        $this->setSheetHeaders($activeSheet, $headers);
        
        // 填充数据
        $row = 2;
        if (!empty($data['trafficWay']) && is_array($data['trafficWay'])) {
            foreach ($data['trafficWay'] as $item) {
                if (is_array($item) && isset($item['name']) && isset($item['value'])) {
                    $activeSheet->setCellValue('A' . $row, $item['name'])
                        ->setCellValue('B' . $row, $item['value'])
                        ->setCellValue('C' . $row, isset($item['percentage']) ? $item['percentage'] : '');
                    $row++;
                }
            }
        }
        
        $this->autoSizeColumns($activeSheet, ['A', 'B', 'C']);
    }
    
    /**
     * 创建回收数据上链次数工作表
     */
    private function createPingL2Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        $headers = ['项目名称', '上链次数'];
        $this->setSheetHeaders($activeSheet, $headers);
        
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
        
        $this->autoSizeColumns($activeSheet, ['A', 'B']);
    }
    
    /**
     * 创建上链总重占比统计工作表
     */
    private function createPingR1Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        $headers = ['项目名称', '占比(%)'];
        $this->setSheetHeaders($activeSheet, $headers);
        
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
        
        $this->autoSizeColumns($activeSheet, ['A', 'B']);
    }
    
    /**
     * 创建各地区项目上链次数工作表
     */
    private function createZhuL1Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        $headers = ['城市', '回收链完成率', '已采集上链数量', '待采集上链数量'];
        $this->setSheetHeaders($activeSheet, $headers);
        
        $row = 2;
        if (!empty($data['city']) && is_array($data['city'])) {
            for ($i = 0; $i < count($data['city']); $i++) {
                $activeSheet->setCellValue('A' . $row, $data['city'][$i] ?? '')
                    ->setCellValue('B' . $row, $data['completion_rate'][$i] ?? 0)
                    ->setCellValue('C' . $row, $data['completed_tasks'][$i] ?? 0)
                    ->setCellValue('D' . $row, $data['pending_tasks'][$i] ?? 0);
                $row++;
            }
        }
        
        $this->autoSizeColumns($activeSheet, ['A', 'B', 'C', 'D']);
    }
    
    /**
     * 创建上链总重量统计工作表
     */
    private function createZhuR1Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        $headers = ['城市', '累计上链总重量', '平均线'];
        $this->setSheetHeaders($activeSheet, $headers);
        
        $row = 2;
        if (!empty($data['city']) && is_array($data['city'])) {
            for ($i = 0; $i < count($data['city']); $i++) {
                $activeSheet->setCellValue('A' . $row, $data['city'][$i] ?? '')
                    ->setCellValue('B' . $row, $data['total_weight'][$i] ?? 0)
                    ->setCellValue('C' . $row, $data['average_line'][$i] ?? 0);
                $row++;
            }
        }
        
        $this->autoSizeColumns($activeSheet, ['A', 'B', 'C']);
    }
    
    /**
     * 创建回收完整率联合统计工作表
     */
    private function createZhuR2Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        $headers = ['时间周期', '回收完整率(%)', '回收数据上链次数'];
        $this->setSheetHeaders($activeSheet, $headers);
        
        $row = 2;
        if (!empty($data['category']) && is_array($data['category'])) {
            for ($i = 0; $i < count($data['category']); $i++) {
                $activeSheet->setCellValue('A' . $row, $data['category'][$i] ?? '')
                    ->setCellValue('B' . $row, $data['barData'][$i] ?? 0)
                    ->setCellValue('C' . $row, $data['lineData'][$i] ?? 0);
                $row++;
            }
        }
        
        $this->autoSizeColumns($activeSheet, ['A', 'B', 'C']);
    }
    
    /**
     * 创建上链总重量统计趋势工作表
     */
    private function createZhuR3Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        $headers = ['时间周期', '上链总重量'];
        $this->setSheetHeaders($activeSheet, $headers);
        
        $row = 2;
        if (!empty($data['category']) && is_array($data['category'])) {
            for ($i = 0; $i < count($data['category']); $i++) {
                $activeSheet->setCellValue('A' . $row, $data['category'][$i] ?? '')
                    ->setCellValue('B' . $row, $data['barData'][$i] ?? 0);
                $row++;
            }
        }
        
        $this->autoSizeColumns($activeSheet, ['A', 'B']);
    }
    
    /**
     * 创建分析雷达图工作表
     */
    private function createTop1Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        $headers = ['指标', '得分', '指标说明'];
        $this->setSheetHeaders($activeSheet, $headers);
        
        $row = 2;
        if (!empty($data['categories']) && is_array($data['categories']) &&
            !empty($data['indicatorMax']) && is_array($data['indicatorMax'])) {
            for ($i = 0; $i < min(count($data['categories']), count($data['indicatorMax'])); $i++) {
                $indicatorText = $data['indicator'][$i]['text'] ?? '';
                
                $activeSheet->setCellValue('A' . $row, $data['categories'][$i] ?? '')
                    ->setCellValue('B' . $row, $data['indicatorMax'][$i] ?? 0)
                    ->setCellValue('C' . $row, $indicatorText);
                $row++;
            }
        }
        
        $this->autoSizeColumns($activeSheet, ['A', 'B', 'C']);
    }
    
    /**
     * 创建地图顶部统计工作表
     */
    private function createMapTop1Sheet($data)
    {
        $activeSheet = $this->spreadsheet->getActiveSheet();
        
        $headers = ['指标', '数值'];
        $this->setSheetHeaders($activeSheet, $headers);
        
        $activeSheet->setCellValue('A2', '回收数据累计上链次数')
            ->setCellValue('B2', $data['blockchain_count'] ?? 0);
        $activeSheet->setCellValue('A3', '完整回收链上链次数')
            ->setCellValue('B3', $data['complete_chain_count'] ?? 0);
        $activeSheet->setCellValue('A4', '回收产品累计上链重量')
            ->setCellValue('B4', $data['total_weight'] ?? 0);
        $activeSheet->setCellValue('A5', '整体回收链完整率占比')
            ->setCellValue('B5', $data['completion_rate'] ?? 0);
        
        $this->autoSizeColumns($activeSheet, ['A', 'B']);
    }
    
    /**
     * 设置工作表表头
     */
    private function setSheetHeaders($activeSheet, $headers)
    {
        $column = 'A';
        foreach ($headers as $header) {
            $activeSheet->setCellValue($column . '1', $header);
            $column++;
        }
        
        // 设置表头样式
        $lastColumn = chr(ord('A') + count($headers) - 1);
        $activeSheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        $activeSheet->getStyle('A1:' . $lastColumn . '1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');
    }
    
    /**
     * 自动调整列宽
     */
    private function autoSizeColumns($activeSheet, $columns)
    {
        foreach ($columns as $column) {
            $activeSheet->getColumnDimension($column)->setWidth(30);
        }
    }
    
    /**
     * 输出Excel文件
     */
    private function outputExcel($filename)
    {
        // 清理输出缓冲区
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        
        // 设置响应头
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        
        // 创建写入器并输出
        $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($this->spreadsheet, 'Xlsx');
        $writer->save('php://output');
        
        exit;
    }
}