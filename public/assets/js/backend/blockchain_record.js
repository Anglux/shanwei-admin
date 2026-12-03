define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'blockchain_record/index' + location.search,
                    // edit_url: 'blockchain_record/edit',
                    table: 'blockchain_record',
                }
            });

            var table = $("#table");


            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                fixedColumns: true,
                fixedRightNumber: 1,
                searchFormVisible: true,
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('任务ID')},
                        {field: 'project.category_id', title: __('Type'), searchList: Config.categoryList, formatter: Table.api.formatter.normal},
                        {field: 'project.sub_category_id', title: __('Subtype'), searchList: Config.subCategoryList, formatter: Table.api.formatter.normal},
                        {field: 'project.name', title: __('Name'), operate: 'LIKE', table: table, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'project.intro', title: __('项目背景'), operate: 'LIKE', table: table, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'project.start_time', title: __('Start_time'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'project.address', title: __('Address'), operate: false, table: table, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'project.image', title: __('项目图片'), operate: false, events: Table.api.events.image, formatter: Table.api.formatter.image},
                        {field: 'project.events', title: __('关键事件'), operate: false, formatter: Table.api.formatter.content},
                        {field: 'vid.tx_id', title: __('区块链证书编号'), operate: false, events: Table.api.events.image, formatter: function (value, row, index) {
                                // 如果没有，显示/
                                return value ? value : '/';
                            }},

                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate,
                            buttons: [
                                {
                                    name: 'detail',
                                    text: '查看详情',
                                    title: '查看详情',
                                    classname: 'btn btn-xs btn-primary btn-dialog',
                                    icon: 'fa fa-list',
                                    url: 'blockchain_record/detail?ids={ids}'
                                }
                            ]
                        }
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        add: function () {
            Controller.api.bindevent();
        },
        edit: function () {
            Controller.api.bindevent();
        },
        detail: function () {
            Controller.api.bindevent();
            $(".layer-close").click(function () {
                var index = parent.layer.getFrameIndex(window.name); //先得到当前iframe层的索引
                parent.layer.close(index); //再执行关闭
            })
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    return Controller;
});
