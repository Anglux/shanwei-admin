

## 脚本

### 查询任务上链结果
/www/server/php/74/bin/php /www/wwwroot/www.shanweitech.com/think  chainQuery

### 定时处理任务上链操作
/www/server/php/74/bin/php /www/wwwroot/www.shanweitech.com/think  taskChain

### 生成VID
/www/server/php/74/bin/php /www/wwwroot/www.shanweitech.com/think  vidGenerate

### 创建缺失的统计数据
php think task:create-missing-statistics

### 更新上链完成状态
php think task:update-chain-complete

### 更新已采集任务数脚本
php think task:update-collected-count