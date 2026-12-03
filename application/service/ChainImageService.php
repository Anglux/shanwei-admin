<?php

namespace app\service;

use app\common\library\ChainImage;

class ChainImageService
{
    /**
     * 计算文字实际渲染高度（考虑换行）
     * @param string $text 文字内容
     * @param int $fontSize 字号
     * @param int $maxWidth 最大宽度，0表示不限制
     * @param float $lineHeight 行高倍数
     * @param int $maxLines 最大行数，0表示不限制
     * @return int 实际渲染高度(px)
     */
    private function calcTextHeight($text, $fontSize, $maxWidth = 0, $lineHeight = 1.8, $maxLines = 0, $breakOnPipe = false, $ellipsis = true)
    {
        if (empty($text)) {
            return $fontSize;
        }

        // 处理 <sub>...</sub> 标签：宽度测量前先把标签去掉（仅留标签内字符），
        // 避免 imagettfbbox 把 <sub>2</sub> 当成多字符导致宽度计算偏大
        $text = preg_replace('/<sub>(.*?)<\/sub>/u', '$1', $text);

        // 无宽度限制，单行
        if (!$maxWidth) {
            return $fontSize;
        }

        $fontFile = ROOT_PATH . 'public/assets/fonts/SIMYOU.TTF';
        if (!file_exists($fontFile)) {
            $fontFile = ROOT_PATH . 'public/static/fonts/simhei.ttf';
        }

        $lines = ChainImage::wrapText($text, $fontSize, $fontFile, $maxWidth, $breakOnPipe);
        $lineCount = count($lines);

        if ($maxLines > 0 && $lineCount > $maxLines) {
            $lineCount = $maxLines;
        }

        if ($lineCount <= 1) {
            return $fontSize;
        }

        // 第一行高度 = fontSize，后续每行间距 = fontSize * lineHeight
        return $fontSize + ($lineCount - 1) * $fontSize * $lineHeight;
    }

    public function createImage($data)
    {
        // 背景图片路径
        $backgroundPath = ROOT_PATH . 'public/assets/img/chain_back_image.png';

        // 统一间距配置
        $labelFontSize = 18;   // 标签字号
        $valueFontSize = 14;  // 内容字号
        $blockGap = 30;       // 块与块之间的额外间距
        $labelValueGap = 10;  // 标签与内容之间的额外间距
        $startY = 140;        // 起始Y坐标
        $maxTextWidth = 300;  // 文字最大宽度，避免被右侧图案遮挡
        $lineHeight = 1.8;

        $currentY = $startY;
        $x = 430;
        $texts = [];

        // 第一块：项目分类
        $categoryHeight = $this->calcTextHeight($data['category_name'], $labelFontSize, $maxTextWidth, $lineHeight, 3);
        $texts[] = [
            'text' => $data['category_name'],
            'x' => $x,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0],
            'max_width' => $maxTextWidth,
            'line_height' => $lineHeight,
            'max_lines' => 3
        ];
        $currentY += $categoryHeight + $blockGap;

        // 第二块：项目名称
        $projectHeight = $this->calcTextHeight($data['project_name'], $labelFontSize, $maxTextWidth, $lineHeight, 3);
        $texts[] = [
            'text' => $data['project_name'],
            'x' => $x,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0],
            'max_width' => $maxTextWidth,
            'line_height' => $lineHeight,
            'max_lines' => 3
        ];
        $currentY += $projectHeight + $blockGap;

        // 第三块：区块链VID
        $texts[] = [
            'text' => '区块链VID: ',
            'x' => $x,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $currentY += $labelFontSize + $labelValueGap;

        $vidHeight = $this->calcTextHeight($data['vid'], $valueFontSize, $maxTextWidth, $lineHeight, 3);
        $texts[] = [
            'text' => $data['vid'],
            'x' => $x,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0],
            'max_width' => $maxTextWidth,
            'line_height' => $lineHeight,
            'max_lines' => 3
        ];
        $currentY += $vidHeight + $blockGap;

        // 第四块：区块链编号（预留位置，未上链时内容为空）
        $texts[] = [
            'text' => '区块链编号: ',
            'x' => $x,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $currentY += $labelFontSize + $labelValueGap;

        $txId = $data['tx_id'] ?? '';
        $txIdHeight = $this->calcTextHeight($txId, $valueFontSize, $maxTextWidth, $lineHeight, 3);
        $texts[] = [
            'text' => $txId,
            'x' => $x,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0],
            'max_width' => $maxTextWidth,
            'line_height' => $lineHeight,
            'max_lines' => 3
        ];
        $currentY += $txIdHeight + $blockGap;

        // 第五块：上链时间
        $texts[] = [
            'text' => '上链时间: ',
            'x' => $x,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $currentY += $labelFontSize + $labelValueGap;

        $texts[] = [
            'text' => $data['chain_time'],
            'x' => $x,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0]
        ];

        // 生成图片
        $result = ChainImage::addTextToImage($backgroundPath, $texts);

        if ($result) {
            // 获取相对路径用于显示
            $relativePath = str_replace(ROOT_PATH . 'public/', '', $result);
            return [
                'code' => 1,
                'msg' => '图片生成成功',
                'data' => [
                    'filename' => basename($result),
                    'path' => $relativePath,
                    'url' => request()->domain() . '/' . $relativePath
                ]
            ];
        } else {
            return [
                'code' => 0,
                'msg' => '图片生成失败'
            ];
        }
    }

    public function createStatImage($data)
    {
        $backgroundPath = ROOT_PATH . 'public/assets/img/chain_back_image.png';

        // 获取图片信息
        $imageInfo = getimagesize($backgroundPath);
        $imageWidth = $imageInfo[0];
        $imageHeight = $imageInfo[1];

        // 布局配置
        $labelFontSize = 20;
        $valueFontSize = 20;
        $labelValueGap = 8;         // 标题与值之间的间距
        $x = 410;                   // 左列起始x
        $colGap = 14;               // 左右列间隙（含|分隔符）
        $leftMaxWidth = 325;        // 左列最大文本宽度
        $rightMaxWidth = 300;       // 右列最大文本宽度
        $fullMaxWidth = 670;        // 全宽最大文本宽度（区块链编号等）
        $lineHeight = 1.5;          // 行高
        $fixedBlockGap = 20;        // 固定块间距

        $fontFile = ROOT_PATH . 'public/assets/fonts/SIMYOU.TTF';
        if (!file_exists($fontFile)) {
            $fontFile = ROOT_PATH . 'public/static/fonts/simhei.ttf';
        }

        // 测量单个字符宽度
        $measureWidth = function ($text, $fontSize) use ($fontFile) {
            $bbox = imagettfbbox($fontSize, 0, $fontFile, $text);
            return $bbox[2] - $bbox[0];
        };

        // ===== 准备内容 =====
        $projectName = $data['project_name'] ?? '';
        $categoryText = '';
        if (!empty($data['category_name'])) {
            $categoryText = $data['category_name'];
        }
        if (!empty($data['sub_category_name'])) {
            if ($categoryText) {
                $categoryText .= ' | ' . $data['sub_category_name'];
            } else {
                $categoryText = $data['sub_category_name'];
            }
        }

        $startDate = date('Y-m-d', strtotime($data['start_date']));
        $endDate = date('Y-m-d', strtotime($data['end_date']));
        $dateText = ($startDate === $endDate) ? $startDate : $startDate . ' 至 ' . $endDate;
        $activityText = $data['activity_count'] . '次';

        $totalWeight = $data['total_weight'];
        // 换算标准：默认 1.11，可由前端传入（最多两位小数）
        $conversionStandard = isset($data['conversion_standard']) && is_numeric($data['conversion_standard']) && $data['conversion_standard'] > 0
            ? round((float)$data['conversion_standard'], 2)
            : 1.11;
        $carbonReduction = round($totalWeight * $conversionStandard, 2);
        $weightText = $totalWeight . 'kg';
        // 注：使用 <sub>2</sub> 标签 + subscript 配置，下标"2"会用 0.6×字号、y 向下偏移手动画出，
        // 避免直接使用 Unicode 下标 ₂（U+2082）在某些字体下渲染异常的问题
        $carbonText = $carbonReduction . ' kgCO<sub>2</sub>e';

        $txId = $data['tx_id'] ?? '';

        // ===== 动态计算 rightX 和 pipeX =====
        // 左列内容：活动日期值（最长的）
        $leftColWidth = max(
            $measureWidth($dateText, $valueFontSize),
            $measureWidth('累计回收重量', $labelFontSize),
            $measureWidth($weightText, $valueFontSize)
        );
        // 右列内容：活动次数值（最长的）
        $rightColWidth = max(
            $measureWidth($activityText, $valueFontSize),
            $measureWidth('碳减排', $labelFontSize),
            $measureWidth($carbonText, $valueFontSize)
        );

        $pipeX = $x + ceil($leftColWidth) + ($colGap / 2);
        // | 与右列文字的额外间距（避免右列文字紧贴 |）
        $rightExtraGap = 20;
        $rightX = $pipeX + ($colGap / 2) + $rightExtraGap;
        // rightMaxWidth 同步缩小，避免超出图片右边
        $rightMaxWidth -= $rightExtraGap;

        // ===== 第一遍：计算总内容高度 =====
        $totalHeight = 0;

        if (!empty($projectName)) {
            $totalHeight += $this->calcTextHeight($projectName, $labelFontSize, 370, $lineHeight, 0, false, false);
        }
        if ($categoryText) {
            $totalHeight += $this->calcTextHeight($categoryText, $valueFontSize, 370, $lineHeight, 0, true, false);
        }
        // 活动日期|次数 块
        $totalHeight += $labelFontSize + $labelValueGap;
        $totalHeight += max(
            $this->calcTextHeight($dateText, $valueFontSize, $leftMaxWidth, $lineHeight, 0, false, false),
            $valueFontSize
        );
        // 回收重量|碳减排 块
        $totalHeight += $labelFontSize + $labelValueGap;
        $totalHeight += max(
            $this->calcTextHeight($weightText, $valueFontSize, $leftMaxWidth, $lineHeight, 0, false, false),
            $this->calcTextHeight($carbonText, $valueFontSize, $rightMaxWidth, $lineHeight, 0, false, false)
        );
        if (!empty($txId)) {
            $totalHeight += $labelFontSize + $labelValueGap;
            $totalHeight += $this->calcTextHeight($txId, $valueFontSize, $fullMaxWidth, $lineHeight, 0, false, false);
        }

        // ===== 首尾 y 写死为固定值（基于样例数据计算后确定）=====
        $topPadding = 60;
        $bottomPadding = 80;
        // 第一行（项目名称）起始 y：固定 120
        $startY = 120;
        // 最后一行（区块链编号标题）起始 y：固定 550
        $lastRowStartY = 530;

        // ===== 计算中间 3 块的累加高度 =====
        $firstRowEndY = $startY;
        if (!empty($projectName)) {
            $firstRowEndY += $this->calcTextHeight($projectName, $labelFontSize, 370, $lineHeight, 0, false, false);
        }

        $categoryHeight = 0;
        if ($categoryText) {
            $categoryHeight = $this->calcTextHeight($categoryText, $valueFontSize, 370, $lineHeight, 0, true, false);
        }
        $dateBlockHeight = $labelFontSize + $labelValueGap + max(
            $this->calcTextHeight($dateText, $valueFontSize, $leftMaxWidth, $lineHeight, 0, false, false),
            $valueFontSize
        );
        $weightBlockHeight = $labelFontSize + $labelValueGap + max(
            $this->calcTextHeight($weightText, $valueFontSize, $leftMaxWidth, $lineHeight, 0, false, false),
            $this->calcTextHeight($carbonText, $valueFontSize, $rightMaxWidth, $lineHeight, 0, false, false)
        );

        $middleTotalHeight = $categoryHeight + $dateBlockHeight + $weightBlockHeight;
        $middleAvailableHeight = $lastRowStartY - $firstRowEndY;
        // 共 4 个间隔：第一行→分类、分类→日期、日期→重量、重量→最后一行
        $middleBlockGap = ($middleAvailableHeight - $middleTotalHeight) / 4;
        $middleBlockGap = max(10, $middleBlockGap); // 最小 10px

        // ===== 第二遍：生成文字配置 =====
        $currentY = $startY;
        $texts = [];

        // 项目名称
        if (!empty($projectName)) {
            $projectHeight = $this->calcTextHeight($projectName, $labelFontSize, 370, $lineHeight, 0, false, false);
            $texts[] = [
                'text' => $projectName,
                'x' => $x,
                'y' => $currentY,
                'font_size' => $labelFontSize,
                'color' => [0, 0, 0],
                'max_width' => 370,
                'line_height' => $lineHeight,
                'ellipsis' => false
            ];
            $currentY += $projectHeight + $middleBlockGap;
        }

        // 分类名称
        if ($categoryText) {
            $texts[] = [
                'text' => $categoryText,
                'x' => $x,
                'y' => $currentY,
                'font_size' => $valueFontSize,
                'color' => [0, 0, 0],
                'max_width' => 370,
                'line_height' => $lineHeight,
                'break_on_pipe' => true,
                'ellipsis' => false
            ];
            $currentY += $categoryHeight + $middleBlockGap;
        }

        // ===== 活动日期 | 活动次数 =====
        // 标题行
        $texts[] = [
            'text' => '活动日期',
            'x' => $x,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $texts[] = [
            'text' => '|',
            'x' => $pipeX,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $texts[] = [
            'text' => '活动次数',
            'x' => $rightX,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $currentY += $labelFontSize + $labelValueGap;

        // 值行
        $dateHeight = $this->calcTextHeight($dateText, $valueFontSize, $leftMaxWidth, $lineHeight, 0, false, false);
        $texts[] = [
            'text' => $dateText,
            'x' => $x,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0],
            'max_width' => $leftMaxWidth,
            'line_height' => $lineHeight,
            'ellipsis' => false
        ];
        $texts[] = [
            'text' => '|',
            'x' => $pipeX,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0]
        ];
        $texts[] = [
            'text' => $activityText,
            'x' => $rightX,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0]
        ];
        $currentY += max($dateHeight, $valueFontSize) + $middleBlockGap;

        // ===== 累计回收重量 | 碳减排 =====
        $texts[] = [
            'text' => '累计回收重量',
            'x' => $x,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $texts[] = [
            'text' => '|',
            'x' => $pipeX,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $texts[] = [
            'text' => '碳减排',
            'x' => $rightX,
            'y' => $currentY,
            'font_size' => $labelFontSize,
            'color' => [0, 0, 0]
        ];
        $currentY += $labelFontSize + $labelValueGap;

        $weightHeight = $this->calcTextHeight($weightText, $valueFontSize, $leftMaxWidth, $lineHeight, 0, false, false);
        $texts[] = [
            'text' => $weightText,
            'x' => $x,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0],
            'max_width' => $leftMaxWidth,
            'line_height' => $lineHeight,
            'ellipsis' => false
        ];
        $texts[] = [
            'text' => '|',
            'x' => $pipeX,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0]
        ];
        $carbonHeight = $this->calcTextHeight($carbonText, $valueFontSize, $rightMaxWidth, $lineHeight, 0, false, false);
        $texts[] = [
            'text' => $carbonText,
            'x' => $rightX,
            'y' => $currentY,
            'font_size' => $valueFontSize,
            'color' => [0, 0, 0],
            'max_width' => $rightMaxWidth,
            'line_height' => $lineHeight,
            'ellipsis' => false,
            'subscript' => true
        ];
        // 碳减排底部小字说明（灰色小字号）
        $texts[] = [
            'text' => '（根据此产品市场平均换算值换算）',
            'x' => $rightX - 50,
            'y' => $currentY + $valueFontSize + 14,
            'font_size' => 12,
            'color' => [128, 128, 128],
            'max_width' => $rightMaxWidth,
            'line_height' => 1.4,
            'ellipsis' => false
        ];
        $currentY += max($weightHeight, $carbonHeight) + $middleBlockGap;

        // ===== 区块链编号（最后一行，固定 y = 550）=====
        if (!empty($txId)) {
            $currentY = $lastRowStartY;
            $texts[] = [
                'text' => '区块链编号',
                'x' => $x,
                'y' => $currentY,
                'font_size' => $labelFontSize,
                'color' => [0, 0, 0]
            ];
            $currentY += $labelFontSize + $labelValueGap;

            $txIdHeight = $this->calcTextHeight($txId, $valueFontSize, $fullMaxWidth, $lineHeight, 0, false, false);
            // 区块链编号右侧会被背景图案遮挡，按宽度阈值拆成多行绘制
            $txIdWrapWidth = 380;
            $txFontFile = $fontFile;
            $txLines = ChainImage::wrapText($txId, $valueFontSize, $txFontFile, $txIdWrapWidth, false);
            if (empty($txLines)) {
                $txLines = [$txId];
            }
            foreach ($txLines as $lineIndex => $txLine) {
                $texts[] = [
                    'text' => $txLine,
                    'x' => $x,
                    'y' => $currentY,
                    'font_size' => $valueFontSize,
                    'color' => [0, 0, 0],
                    'max_width' => $txIdWrapWidth,
                    'line_height' => $lineHeight,
                    'ellipsis' => false
                ];
                // 除最后一行外，每行绘制后下移一行
                if ($lineIndex < count($txLines) - 1) {
                    $currentY += $valueFontSize * $lineHeight;
                }
            }
        }

        $result = ChainImage::addTextToImage($backgroundPath, $texts);

        if ($result) {
            $relativePath = str_replace(ROOT_PATH . 'public/', '', $result);
            return [
                'code' => 1,
                'msg' => '图片生成成功',
                'data' => [
                    'filename' => basename($result),
                    'path' => $relativePath,
                    'url' => request()->domain() . '/' . $relativePath
                ]
            ];
        } else {
            return [
                'code' => 0,
                'msg' => '图片生成失败'
            ];
        }
    }
}