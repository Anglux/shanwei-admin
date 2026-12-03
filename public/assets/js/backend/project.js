define(['jquery', 'bootstrap', 'backend', 'table', 'form', 'template'], function ($, undefined, Backend, Table, Form, Template) {

    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'project/index' + location.search,
                    add_url: 'project/add',
                    edit_url: 'project/edit',
                    del_url: 'project/del',
                    multi_url: 'project/multi',
                    import_url: 'project/import',
                    table: 'project',
                }
            });

            var table = $("#table");

            //修改默认弹出框大小
            $(".btn-add").data("area", ["80%","80%"]);
            //修改默认弹出框大小
            table.on('load-success.bs.table', function (data) {
                $(".btn-editone").data("area", ["80%","80%"]);
            });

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
                        {field: 'id', title: __('Id')},
                        {field: 'category_id', title: __('Type'), searchList: Config.categoryList, operate: '=', formatter: function (value, row, index) {
                                return row.category_name || '无';
                            }},
                        {field: 'sub_category_id', title: __('Subtype'), searchList: Config.subCategoryList, operate: '=', formatter: function (value, row, index) {
                                return row.sub_category_name || '无';
                            }},

                        {field: 'name', title: __('Name'), operate: 'LIKE', table: table, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'product_name', title: __('Product_name'), operate: 'LIKE', table: table, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'start_time', title: __('Start_time'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'address', title: __('Address'), operate: false, table: table, class: 'autocontent', formatter: Table.api.formatter.content},

                        {field: 'tx_id', title: __('区块链编号'), operate: false},

                        {field: 'status', title: __('Status'), searchList: {"normal":__('Normal'),"hidden":__('Hidden')}, formatter: Table.api.formatter.status},
                        {field: 'intro', title: __('项目背景'), operate: false, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'events', title: __('关键事件'), operate: false, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'createtime', title: __('Createtime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'updatetime', title: __('Updatetime'), operate:false, addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate,
                            buttons: [
                                {
                                    name: 'download_cert',
                                    text: __('下载证书'),
                                    title: __('下载证书'),
                                    classname: 'btn btn-xs btn-info btn-dialog',
                                    url: function (row) {
                                        return 'project/download_cert?id=' + row.id;
                                    },
                                    extend: 'data-area=\'["800px", "560px"]\''
                                },
                                // {
                                //     name: 'download_chain',
                                //     text: __('下载证书'),
                                //     title: __('下载证书'),
                                //     classname: 'btn btn-xs btn-default btn-magic btn-ajax',
                                //     url: function (row) {
                                //         return 'Toolchain_vid/downloadChain?task_id=' + row.task_id;
                                //     },
                                //     success: function (data, ret) {
                                //         if (ret.code === 1) {
                                //             // 创建隐藏的a标签进行下载
                                //             var downloadLink = document.createElement('a');
                                //             downloadLink.href = ret.data.url; // 假设返回数据中包含图片URL
                                //             downloadLink.download = ret.data.filename || 'image.jpg'; // 设置下载文件名
                                //             downloadLink.style.display = 'none';
                                //
                                //             document.body.appendChild(downloadLink);
                                //             downloadLink.click();
                                //             document.body.removeChild(downloadLink);
                                //
                                //             Layer.msg('图片下载成功');
                                //         } else {
                                //             Layer.alert(ret.msg);
                                //         }
                                //         // 如果需要阻止成功提示，则必须使用return false;
                                //         // return false;
                                //     },
                                //     error: function (data, ret) {
                                //         console.log(data, ret);
                                //         Layer.alert(ret.msg);
                                //         return false;
                                //     }
                                // },
                            ]
                        }
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        download_cert: function () {
            Form.api.bindevent($("#download-cert-form"), function (data, ret) {
                var index = parent.Layer.getFrameIndex(window.name);
                if (ret.code === 1 && ret.data.url) {
                    var downloadLink = document.createElement('a');
                    downloadLink.href = ret.data.url;
                    downloadLink.download = ret.data.filename || 'certificates.zip';
                    downloadLink.style.display = 'none';
                    document.body.appendChild(downloadLink);
                    downloadLink.click();
                    document.body.removeChild(downloadLink);
                    parent.Toastr.success('证书下载成功');
                    parent.Layer.close(index);
                }
                return false;
            });
        },
        recyclebin: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    'dragsort_url': ''
                }
            });

            var table = $("#table");

            // 初始化表格
            table.bootstrapTable({
                url: 'project/recyclebin' + location.search,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id')},
                        {field: 'name', title: __('Name'), align: 'left'},
                        {
                            field: 'deletetime',
                            title: __('Deletetime'),
                            operate: 'RANGE',
                            addclass: 'datetimerange',
                            formatter: Table.api.formatter.datetime
                        },
                        {
                            field: 'operate',
                            width: '140px',
                            title: __('Operate'),
                            table: table,
                            events: Table.api.events.operate,
                            buttons: [
                                {
                                    name: 'Restore',
                                    text: __('Restore'),
                                    classname: 'btn btn-xs btn-info btn-ajax btn-restoreit',
                                    icon: 'fa fa-rotate-left',
                                    url: 'project/restore',
                                    refresh: true
                                },
                                {
                                    name: 'Destroy',
                                    text: __('Destroy'),
                                    classname: 'btn btn-xs btn-danger btn-ajax btn-destroyit',
                                    icon: 'fa fa-times',
                                    url: 'project/destroy',
                                    refresh: true
                                }
                            ],
                            formatter: Table.api.formatter.operate
                        }
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },

        add: function () {
            Controller.api.bindevent();
            $(document).on("fa.event.appendfieldlist", "#first-table .btn-append", function (e, obj) {
                //绑定动态下拉组件
                Form.events.selectpage(obj);
            });
        },
        edit: function () {
            Controller.api.bindevent();
            $(document).on("fa.event.appendfieldlist", "#first-table .btn-append", function (e, obj) {
                //绑定动态下拉组件
                Form.events.selectpage(obj);
            });
        },
        user_project: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    'dragsort_url': ''
                }
            });
            var table = $("#table");

            var mobile = $("mobile").val();

            // 初始化表格
            table.bootstrapTable({
                url: 'project/user_project' + location.search,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id')},
                        {field: 'name', title: __('Name'), operate: 'LIKE', table: table, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'product_name', title: __('Product_name'), operate: 'LIKE', table: table, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'start_time', title: __('Start_time'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'address', title: __('Address'), operate: false, table: table, class: 'autocontent', formatter: Table.api.formatter.content},

                        {field: 'intro', title: __('项目背景'), operate: false, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'events', title: __('关键事件'), operate: false, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'createtime', title: __('Createtime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},

                    ]
                ],
                search:false,
                showToggle: false,
                showColumns: false,
                commonSearch: false,
                showExport: false
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    return Controller;
});
