<?php

namespace app\service\dashboard_v3;

use think\Db;

/**
 * 完成率分数计算服务
 * 同级筛选颗粒度解释例子：筛选河北省、低值产品回收、志愿者回收，
 * 则对比的是 河北省、低值产品回收这个筛选条件下，和志愿者同等级别的所有项目中最高值的回收完整率。
 * 其他数值的对比颗粒度规则一致。
 *
 * 回收完整率计算规则：(当前筛选条件下已完成上链任务链数量 / 当前筛选条件下总任务链数量)
 * 回收完整率分数：当前筛选条件下的回收完整率/  当前筛选条件下同级颗粒度中回收完整率最高的数值 * 100
 *
 * 当前筛选条件下的回收完整率 是指 已上链 / 总任务数 = 完整率。
 *
 * 完整率分数 是指 当前完整率 / 最高省份的完整率
 *
 * 最高省份完整率计算
 * 1.有省份筛选时：取所有省份完整率中的最大值
 * 2.无省份筛选时：取所有省份完整率相加，再除以省份数量，得到平均值。
 * 全国平均值 ：省份A: 85%，省份B: 92% ，省份C: 78% ，就是(85+ 92+ 78) / 3。
 */
class CompletionScoreService
{
    /**
     * 获取完成率分数
     * @param array $params 筛选参数
     * @return array [分数, 完成率百分比]
     */
    public static function getCompletionScore($params)
    {
        try {
            // 参数预处理
            $validatedParams = self::validateParams($params);

            // 获取当前统计数据
            $currentStats = self::getCurrentStats($validatedParams);
            if (!$currentStats['has_data']) {
                return [0, 0];
            }

            // 计算基准值
            $benchmark = self::calculateBenchmarkValue($validatedParams);

            // 计算最终分数
            $score = self::calculateFinalScore($currentStats['rate'], $benchmark);

            //回收完整率计算规则：(当前筛选条件下已完成上链任务链数量 / 当前筛选条件下总任务链数量)
            //回收完整率分数：当前筛选条件下的回收完整率/  当前筛选条件下同级颗粒度中回收完整率最高的数值 * 100

            return [$score, $currentStats['rate']];

        } catch (\Exception $e) {
            self::logError('完成率分数计算失败', $e, $params);
            return [0, 0];
        }
    }

    /**
     * 参数验证和预处理
     */
    private static function validateParams($params)
    {
        $validated = [];

        // 省份代码验证
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $validated['province_code'] = $params['province_code'];
        }

        // 角色ID验证
        if (isset($params['role_id']) && $params['role_id']) {
            $validated['role_id'] = intval($params['role_id']);
        }

        // 时间范围验证
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $start = intval($params['start_time']);
            $end = intval($params['end_time']);
            if ($start <= $end) {
                $validated['start_time'] = $start;
                $validated['end_time'] = $end;
            }
        }

        // 分类ID验证
        if (isset($params['category_id']) && $params['category_id']) {
            $validated['category_id'] = intval($params['category_id']);
        }

        // 子分类ID验证
        if (isset($params['sub_category_id']) && $params['sub_category_id']) {
            $validated['sub_category_id'] = intval($params['sub_category_id']);
        }

        return $validated;
    }

    /**
     * 获取当前筛选条件下的统计数据
     * 保持原有的查询逻辑不变
     */
    private static function getCurrentStats($params)
    {
        // 构建查询条件 - 当前筛选条件（保持原有逻辑）
        $tableAlias = 'ts';
        $query = Db::name('task_statistics')->alias($tableAlias);

        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', "{$tableAlias}.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']));
        }

        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where("{$tableAlias}.province_code", $params['province_code']);
        }

        if (isset($params['role_id']) && $params['role_id']) {
            $roleId = intval($params['role_id']);
            $query->where("FIND_IN_SET('{$roleId}', {$tableAlias}.collector_role_ids)");
        }

        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->where("{$tableAlias}.first_task_time", '>=', intval($params['start_time']))
                ->where("{$tableAlias}.first_task_time", '<=', intval($params['end_time']));
        }

        if (isset($params['category_id']) && $params['category_id']) {
            $query->where("{$tableAlias}.category_id", intval($params['category_id']));
        }

        if (isset($params['sub_category_id']) && $params['sub_category_id']) {
            $query->where("{$tableAlias}.sub_category_id", intval($params['sub_category_id']));
        }

        // 统计当前筛选条件下的任务链数和完成数（保持原有逻辑）
        $result = $query->field([
            "COUNT(*) as total_chains",
            "SUM(IF({$tableAlias}.is_chain_complete = 1, 1, 0)) as completed_chains"
        ])->find();

        // 总数
        $total = $result['total_chains'] ?? 0;
        // 已上链总数
        $completed = $result['completed_chains'] ?? 0;

        if ($total == 0) {
            return [
                'has_data' => false,
                'total' => 0,
                'completed' => 0,
                'rate' => 0
            ];
        }

        // 完整率
        $completionRate = $total ? round($completed / $total * 100, 2) : 0;

        return [
            'has_data' => true,
            'total' => $total,
            'completed' => $completed,
            'rate' => $completionRate
        ];
    }

    /**
     * 计算基准值（保持原有的查询逻辑不变）
     */
    private static function calculateBenchmarkValue($params)
    {
        try {
            // 基础查询构建器（不包含省份条件）- 保持原有逻辑
            $tableAlias = 'ts';
            $baseQuery = Db::name('task_statistics')->alias($tableAlias)
                ->whereNotNull("{$tableAlias}.province_code")  // 过滤无省份的数据
                ->where("{$tableAlias}.province_code", '<>', '');  // 过滤空字符串

            if (!empty($params['admin_id'])) {
                $baseQuery->join('admin_project ap', "{$tableAlias}.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']));
            }

            // 复制相同的筛选条件（不包含省份条件）- 保持原有逻辑
            if (isset($params['role_id']) && $params['role_id']) {
                $roleId = intval($params['role_id']);
                $baseQuery->where("FIND_IN_SET('{$roleId}', {$tableAlias}.collector_role_ids)");
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $baseQuery->where("{$tableAlias}.first_task_time", '>=', intval($params['start_time']))
                    ->where("{$tableAlias}.first_task_time", '<=', intval($params['end_time']));
            }

            if (isset($params['category_id']) && $params['category_id']) {
                $baseQuery->where("{$tableAlias}.category_id", intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $baseQuery->where("{$tableAlias}.sub_category_id", intval($params['sub_category_id']));
            }

            // 按省份分组统计每个省份的数据 - 保持原有逻辑
            $provinceResults = $baseQuery->field([
                "{$tableAlias}.province_code",
                "COUNT(*) as total_chains",
                "SUM(IF({$tableAlias}.is_chain_complete = 1, 1, 0)) as completed_chains"
            ])->group("{$tableAlias}.province_code")->select();

            $provinceRate = [];
            foreach ($provinceResults as $item) {
                // 总数
                $total = $item['total_chains'] ?? 0;
                // 已上链总数
                $completed = $item['completed_chains'] ?? 0;
                if ($total == 0) {
                    continue;
                }
                // 完整率
                $rate = $total ? round($completed / $total * 100, 2) : 0;
                $provinceRate[$item['province_code']] = $rate;
            }

//            if (isset($params['province_code']) && $params['province_code'] !== '') {
//                // 有省份筛选时：对比基准 = 所有省份数据最高的省份
//                $compareBase = max($provinceRate);
//            } else {
//                // 无省份筛选时：对比基准 = 所有省份数据相加 / 省份数量
//                $compareBase = array_sum($provinceRate) / count($provinceRate);
//            }
            // 回收完整率分数：当前筛选条件下的回收完整率/  当前筛选条件下同级颗粒度中回收完整率最高的数值 * 100
            $compareBase = max($provinceRate);

            return $compareBase;

        } catch (\Exception $e) {
            self::logError('基准值计算失败', $e, $params);
            return 0;
        }
    }

    /**
     * 计算最终分数
     */
    private static function calculateFinalScore($currentRate, $benchmark)
    {
        if ($benchmark <= 0) {
            return 0;
        }

        if ($currentRate > $benchmark) {
            // 当前完整率大于基准值，会超过100，所以直接返回一百
            return 100;
        }
        // 完整率分数 = 当前完整率 / 基准值 * 100
        $score = ($currentRate / $benchmark) * 100;
        return round($score);
    }

    /**
     * 记录错误日志
     */
    private static function logError($message, \Exception $e, $params = [])
    {
        $context = [
            'params' => $params,
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ];
        \think\Log::error($message, $context);
    }
}