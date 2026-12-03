var url = window.location.origin + '/system.php/dashboard';
var vm = new Vue({
    el: '#app',
    data: function () {
        return {
            provinceValue: '',
            provinceOptions: [
                { value: '1', label: '上海' },
                { value: '2', label: '北京' },
                { value: '3', label: '郑州' },
            ],
            dateType: '',
            dateValue: '',
            dateTypeOptions: [
                { value: 'day', label: '日' },
                { value: 'week', label: '周' },
                { value: 'month', label: '月' },
                { value: 'year', label: '年' }
            ],
            pickerConfig: {
                day: {
                    type: 'date',
                    placeholder: '选择日期',
                    format: 'yyyy-MM-dd'
                },
                week: {
                    type: 'week',
                    placeholder: '选择周',
                    format: 'yyyy 第 WW 周'
                },
                month: {
                    type: 'month',
                    placeholder: '选择月',
                    format: 'yyyy-MM'
                },
                year: {
                    type: 'year',
                    placeholder: '选择年',
                    format: 'yyyy'
                }
            },
            level1Id: '',
            level2Id: '',
            roleId: '',
            // 模拟数据（实际项目中可以从API获取）
            originalData: [
                {
                    id: 1,
                    pid: 0,
                    name: '低价回收',
                    children: [
                        {
                            id: 4,
                            pid: 1,
                            name: '低价回收AAA',
                            children: [
                                { id: 7, pid: 4, name: '管理员' },
                                { id: 8, pid: 4, name: '操作员' }
                            ]
                        },
                        {
                            id: 5,
                            pid: 1,
                            name: '低回收BBB',
                            children: [
                                { id: 9, pid: 5, name: '审核员' },
                                { id: 10, pid: 5, name: '财务' }
                            ]
                        }
                    ]
                },
                {
                    id: 2,
                    pid: 0,
                    name: '高值回收产品',
                    children: [
                        {
                            id: 6,
                            pid: 2,
                            name: '高值回收CCC',
                            children: [
                                { id: 11, pid: 6, name: '超级管理员' },
                                { id: 12, pid: 6, name: '审计员' }
                            ]
                        }
                    ]
                },
                {
                    id: 3,
                    pid: 0,
                    name: '其它种类',
                    children: []
                }
            ],

            level1Options: [],
            level2Options: [],
            roleOptions: []
        }
    },
    computed: {
        currentPickerType() {
            return this.pickerConfig[this.dateType]?.type || 'date'
        },
        pickerPlaceholder() {
            return this.pickerConfig[this.dateType]?.placeholder || '选择日期'
        },
        pickerFormat() {
            return this.pickerConfig[this.dateType]?.format || 'yyyy-MM-dd'
        }
    },
    created() {
        // 初始化一级选项
        // this.level1Options = this.originalData;
        // 默认请求
        // getEchartsData()
    },

    methods: {
        handleDateTypeChange() {
            // 切换日期类型时清空已选值
            this.dateValue = ''
        },
        // 一级选择变化
        handleLevel1Change(id) {
            // 清空下级选择
            this.level2Id = '';
            this.roleId = '';
            // this.roleOptions = [];

            if (!id) {
                this.level2Options = [];
                return;
            }

            // 查找选中的一级项目
            const selectedLevel1 = this.originalData.find(item => item.id === id);

            // 设置二级选项
            this.level2Options = selectedLevel1?.children || [];
        },

        // 二级选择变化
        handleLevel2Change(id) {
            // 清空下级选择
            this.roleId = '';

            if (!id) {
                this.roleOptions = [];
                return;
            }

            // 查找选中的二级项目
            // const selectedLevel2 = this.level2Options.find(item => item.id === id);

            // 设置角色选项
            // this.roleOptions = selectedLevel2?.children || [];
        },
        // 查询
        onSubmit() {
            const params = {
                category_id: this.level1Id,
                sub_category_id: this.level2Id,
                role_id: this.roleId,
                date_type: this.dateType,
                date: this.dateValue,
                province_code: this.provinceValue
            }
            // 获取内容
            // console.log(params);
            // console.log(ping1);
            getEcharts(params)
        },
        // 导出
        onExports() {
            const params = {
                category_id: this.level1Id,
                sub_category_id: this.level2Id,
                role_id: this.roleId,
                date_type: this.dateType,
                date: this.dateValue,
                province_code: this.provinceValue
            }

            getExports(params);
        },
    }
})


// 请求echarts 图表内容
function getEcharts(params) {
    $.ajax({
        type: "get",
        url: url + '/content',
        data: params,
        success: function (data) {
            // 模拟 ping1(‘需要更新的参数在对应的js 进行数据展示’)
            ping1(data.pingL1)
            ping2(data.pingL2)
            pingR1(data.pingR1)
            zhuL1(data.zhuL1)
            zhuR1(data.zhuR1)
            zhuR2(data.zhuR2)
            zhuR3(data.zhuR3)
            top1(data.top1)
            // mapData({ name: '上海市', value: 2843.1, level: 'province', cityCode: 310000})
            mapData(data.map)

            $('#p-i-value-1').text(data.mapTop1.blockchain_count);
            $('#p-i-value-2').text(data.mapTop1.complete_chain_count);
            $('#p-i-value-3').text(data.mapTop1.total_weight);
            $('#p-i-value-4').text(data.mapTop1.completion_rate);

        }
    });
}

// 导出
function getExports(params) {
    // 构建查询参数
    var urlParams = new URLSearchParams();
    for (var key in params) {
        if (params[key] !== undefined && params[key] !== null && params[key] !== '') {
            urlParams.append(key, params[key]);
        }
    }

    // 构建完整URL
    var exportUrl = url + '/export?' + urlParams.toString();

    // 创建隐藏iframe
    var iframe = document.createElement('iframe');
    iframe.style.display = 'none';
    iframe.src = exportUrl;
    document.body.appendChild(iframe);

    // 几秒后移除iframe
    setTimeout(function() {
        document.body.removeChild(iframe);
    }, 30000);
}



// 请求搜索条件
function getEchartsData(params) {
    $.ajax({
        type: "get",
        url: url + '/table',
        data: params,
        success: function (data) {

            // 省份
            vm.provinceOptions = data.province;
            // 类目
            vm.originalData = data.category;
            vm.level1Options = vm.originalData;

            // 角色
            vm.roleOptions = data.role;
            getEcharts()
        }
    });
}
getEchartsData()