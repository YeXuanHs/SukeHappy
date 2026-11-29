<?php
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <title>Installation Page</title>
  <!-- 引入Element CSS -->
  <link rel="stylesheet" href="https://unpkg.com/element-ui/lib/theme-chalk/index.css" />
  <!-- 引入Vue -->
  <script src="https://unpkg.com/vue@2.6.12/dist/vue.js"></script>
  <!-- 引入Element -->
  <script src="https://unpkg.com/element-ui@2.15.6/lib/index.js"></script>
  <!-- 引入axios进行ajax请求 -->
  <script src="https://unpkg.com/axios/dist/axios.min.js"></script>
</head>
<style>
  body {
    background-color: #f5f7fa;
    max-width: 1440px;
    margin: 0 auto;
    padding: 0;
    box-sizing: border-box;
  }

  .interval {
    margin-bottom: 20px;
  }

  .box-card {
    
    padding: 0px 26px;
  }

  .rotatioImage {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center;
    border-radius: 4px;
  }

  .RotatedContent {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    left: 50px;
    margin-top: 10px;
    font-weight: 400;
    display: flex;
    flex-direction: column;
    flex-wrap: wrap;
    align-items: flex-start;
  }

  .RotatedContent.white .small {
    color: #fff;
  }

  .RotatedContent.white .smalldesc {
    color: #ecf5ff;
  }

  .small {
    color: #000;
    font-size: 24px;
    margin-top: 10px;
    font-weight: 700;
    margin: 0;
  }

  .smalldesc {
    color: #606266;
    font-size: 18px;
    margin: 20px 0 30px;
  }

  .itembott {
    display: block;
    font-size: 14px;
    color: #fff;
    background-color: #409eff;
    border-color: #409eff;
    padding: 10px 20px;
    text-align: center;
    border-radius: 1px;
    cursor: pointer;
  }


  .broadcastPage {
    position: relative;
    height: 100%;
  }
</style>

<body>
  <div id="app">
    <el-card class="box-card">
      <el-carousel trigger="click" class="interval" v-loading="loading">
        <el-carousel-item v-for="item in rotationData" :key="item.id">
          <div class="broadcastPage">
            <div :class="'RotatedContent ' + item.theme">
              <h3 class="small">{{ item.caption.title }}</h3>
              <h3 class="smalldesc">{{ item.caption.desc }}</h3>
              <a class="itembott" target="_blank" :href="item.url">{{
                  item.bott
                }}</a>
            </div>
            <img :src="item.imageSrc" alt="Carousel Image" class="rotatioImage" />
          </div>
        </el-carousel-item>
      </el-carousel>
      <el-row :gutter="20">
        <el-col :span="14">
          <el-alert title="安装提醒" type="error" description="每个安装包都附带独立的标识，请勿将安装包发送给他人，同安装包将导致授权被永久封停。请知悉！" class="interval">
          </el-alert>
          <div v-if="installationStatus" class="interval">
            <el-steps :active="stepBar" simple>
              <el-step title="安装配置" icon="el-icon-edit"></el-step>
              <el-step title="开始安装" icon="el-icon-odometer"></el-step>
              <el-step title="安装完成" icon="el-icon-success"></el-step>
            </el-steps>
          </div>
          <div v-else>
            <el-card shadow="hover">
              <el-empty :description="statusDescription"></el-empty>
            </el-card>
          </div>
          <div v-if="stepBar=='1' && installationStatus">
            <el-form status-icon label-width="100px" class="demo-ruleForm" label-position="top">
              <el-form-item label="设置模板后台路径(不是填魔方后台地址)">
                <el-input v-model="form.customBackendUrl" placeholder="请输入模板后台路径/例如：mbadmin"></el-input>
              </el-form-item>
              <el-form-item>
                <el-button @click="generateRandomUrl">生成随机路径</el-button>
                <el-button type="primary" @click="checkUrlExistence" :disabled="adopt">开始安装</el-button>
              </el-form-item>
            </el-form>
          </div>
          <div v-else-if="stepBar=='2'">
            <el-card shadow="hover">
              <el-timeline>
                <el-timeline-item timestamp="下载程序" placement="top">
                  <el-card>
                    <h4>
                      <el-link :type="downloadcode" icon="el-icon-edit">{{
                          downloadtxt
                        }}</el-link>
                    </h4>
                    <el-progress :text-inside="true" :stroke-width="26" :percentage="parseFloat(download)"></el-progress>
                  </el-card>
                </el-timeline-item>
                <el-timeline-item timestamp="安装程序" placement="top">
                  <el-card>
                    <h4>
                      <el-link :type="installcode" icon="el-icon-edit">{{
                          installtxt
                        }}</el-link>
                    </h4>
                    <el-progress :text-inside="true" :stroke-width="26" :percentage="parseFloat(install)"></el-progress>
                  </el-card>
                </el-timeline-item>
              </el-timeline>
            </el-card>
          </div>
          <div v-else-if="stepBar=='3'">
            <el-card shadow="hover">
              <el-descriptions title="安装完成" direction="vertical" :column="1" border>
                <el-descriptions-item label="后台路径">
                  <el-button type="success" size="small">
                    <a :href="adminurl" target="_blank" style="color: #fff">前往后台注册账号</a>
                  </el-button>
                  <el-link style="margin-left: 20px" :href="adminurl" type="primary" target="_blank">
                    {{ adminurl }}</el-link>
                </el-descriptions-item>
                <el-descriptions-item label="注册账号">如首次安装需前往后台点击注册账号进入后台管理</el-descriptions-item>
              </el-descriptions>
            </el-card>
          </div>
        </el-col>
        <el-col :span="10">
          <el-card>
            <el-descriptions class="margin-top interval" title="" :column="2" :size="size" border v-loading="loading" element-loading-text="安装环境检测中！">
              <el-descriptions-item>
                <template slot="label">
                  <i class="el-icon-paperclip"></i>
                  主题版本
                </template>
                {{ version }}(最新)
              </el-descriptions-item>
              <el-descriptions-item>
                <template slot="label">
                  <i class="el-icon-monitor"></i>
                  站点域名
                </template>
                {{ domain }}
              </el-descriptions-item>
              <el-descriptions-item>
                <template slot="label">
                  <i class="el-icon-office-building"></i>
                  运行环境
                </template>
                {{ server }}
              </el-descriptions-item>
              <el-descriptions-item>
                <template slot="label">
                  <i class="el-icon-umbrella"></i>
                  目录权限
                </template>
                <el-tag size="small" :type="path_status">
                  {{ path_status == "success" ? "正常" : "异常" }}
                </el-tag>
              </el-descriptions-item>
              <el-descriptions-item>
                <template slot="label">
                  <i class="el-icon-s-data"></i>
                  PHP版本
                </template>
                {{ php_version }}
              </el-descriptions-item>
              <el-descriptions-item>
                <template slot="label">
                  <i class="el-icon-office-building"></i>
                  线程安全
                </template>
                {{ safeThreads }}
              </el-descriptions-item>
              <el-descriptions-item :span="2">
                <template slot="label">
                  <i class="el-icon-question"></i>
                  SWOOLE
                </template>
                <el-tag size="small" :type="extend">
                  {{ extend == "success" ? "已安装" : "还未安装扩展" }}
                </el-tag>
                <el-link :href="installingExtensions" target="_blank" v-if="extend =='danger'" type="primary" style="margin-left: 10px">扩展安装教程</el-link>
              </el-descriptions-item>
              <el-descriptions-item>
                <template slot="label">
                  <i class="el-icon-coin"></i>
                  Mysql版本
                </template>
                {{ db_version }}
              </el-descriptions-item>
            </el-descriptions>
          </el-card>
        </el-col>
      </el-row>
    </el-card>
  </div>

  <script>
    new Vue({
      el: "#app",
      data: {
        form: {
          customBackendUrl: "",
        },
        stepBar: 1,
        size: "small",
        php_version: null,
        os: null,
        extend: "info",
        safeThreads: null,
        server: null,
        domain: null,
        db_version: null,
        version: null,
        installationStatus: false,
        path_status: "info",
        rotationData: [],
        statusDescription: "正在检测安装环境，请稍后...",
        loading: true,
        adopt: true,
        installingExtensions: "",
        
        downloadcode: "info",
        installcode: "info",
        download: 0,
        install: 0,
        downloadtxt: "等待下载",
        installtxt: "等待安装",
        adminurl: "还未安装完成",
      },
      mounted() {
        axios.get("install.php?step=1")
          .then((response) => {
            if (response.data.code !== 200) {
              if (response.data.code === 2099 && response.data.path !== "") {
                this.$confirm(response.data.msg, '模板安装错误信息', {
                  confirmButtonText: `同意将${response.data.path}修改为${response.data.path}bak`,
                  cancelButtonText: '放弃修改',
                  type: 'warning',
                  closeOnClickModal: false,
                }).then(() => {
                  axios.get(`install.php?step=editFolder&path=${response.data.path}`).then((response) => {
                    this.$message({
                      message: response.data.msg,
                      type: response.data.code === 200 ? "success" : "error",
                    });
                    
                    if (response.data.code === 200) window.location.reload();
                  }).catch((error) => {
                    this.$message({
                      message:
                        (error && error.response && error.response.data && error.response.data.msg) ||
                        (error && error.message) ||
                        "改名请求失败，请手动修改文件夹名称后再试",
                      type: "error",
                    });
                  })
                }).catch((err) => {
                  
                  
                  const isCancel = err === "cancel" || err === "close";
                  this.$message({
                    message: isCancel
                      ? '您已取消修改，请手动修改文件夹名称或删除文件夹后再试！！'
                      : "环境检测请求失败，请刷新重试",
                    type: "error",
                  });
                });
              } else {
                this.$alert(response.data.msg, '模板安装错误提示', {
                  confirmButtonText: '确定',
                  closeOnClickModal: false,
                  callback: action => {}
                });
              }
              
              this.loading = false;
              this.statusDescription = response.data.msg;
              return;
            }
            this.php_version = response.data.php_version;
            this.os = response.data.os;
            this.server = response.data.server;
            this.domain = response.data.domain;
            this.db_version = response.data.db_version;
            this.version = response.data.version;
            this.rotationData = response.data.banner || [];
            this.extend = response.data.extend;
            this.safeThreads = response.data.safeThreads;
            this.path_status = response.data.path_status;
            this.loading = false;
            this.installationStatus = true;
            this.installingExtensions = response.data.installingExtensions;

            if (this.path_status == "success" && this.extend == "success") {
              this.adopt = false;
            }

          })
          .catch((error) => {
            
            this.$message({
              message:
                (error && error.response && error.response.data && error.response.data.msg) ||
                (error && error.message) ||
                "环境检测请求失败，请刷新重试",
              type: "error",
            });
            
            this.loading = false;
            this.statusDescription = "环境检测请求失败，请刷新页面重试";
          });
      },
      methods: {
        generateRandomUrl() {
          
          this.form.customBackendUrl = Math.random()
            .toString(36)
            .substr(2, 6);
        },
        checkUrlExistence() {
          if (this.form.customBackendUrl == "") {
            this.$message({
              message: "请输入模板后台地址",
              type: "error",
            });
            return;
          }

          
          if (!/^[a-zA-Z0-9]+$/.test(this.form.customBackendUrl)) {
            this.$message({
              message: "模板后台地址只能是字母、数字",
              type: "error",
            });
            return;
          }

          if (this.path_status != "success") {
            this.$message({
              message: "请将网站目录权限设置为755",
              type: "error",
            });
            return;
          }

          if (this.extend != "success") {
            this.$message({
              message: "请先安装SWOOLE扩展",
              type: "error",
            });
            return;
          }

          axios
            .get(`install.php?step=2&adminurl=${this.form.customBackendUrl}`)
            .then((response) => {
              if (response.data.code == 200) {
                this.stepBar = 2;
                
                this.getProgram();
              } else {
                this.$alert(response.data.msg, '模板安装错误提示', {
                  confirmButtonText: '确定',
                  closeOnClickModal: false,
                  callback: action => {}
                });
              }
            })
            .catch((error) => {
              this.$alert(
                (error && error.response && error.response.data && error.response.data.msg) ||
                  (error && error.message) ||
                  "请求失败，请检查网络后重试",
                '模板安装错误提示',
                { confirmButtonText: '确定', closeOnClickModal: false }
              );
            });
        },
        
        getProgram() {
          axios
            .get(`install.php?step=3&adminurl=${this.form.customBackendUrl}`)
            .then((response) => {
              if (response.data.code == 200) {
                this.stepBar = 2;
                this.installationProgram();
              } else {
                this.$alert(response.data.msg, '模板安装错误提示', {
                  confirmButtonText: '确定',
                  closeOnClickModal: false,
                  callback: action => {}
                });
              }
            })
            .catch((error) => {
              this.$alert(
                (error && error.response && error.response.data && error.response.data.msg) ||
                  (error && error.message) ||
                  "请求失败，请检查网络后重试",
                '模板安装错误提示',
                { confirmButtonText: '确定', closeOnClickModal: false }
              );
            });
        },

        
        installationProgram() {
          this.downloadtxt = "环境检测中";
          axios.get(`install.php?step=4&action=1`).then((response) => {
            if (response.data.code == 200) {
              
              this.installationProgress();
            } else {
              this.$alert(response.data.msg, '模板安装错误提示', {
                confirmButtonText: '确定',
                closeOnClickModal: false,
                callback: action => {}
              });
              this.downloadtxt = "检测失败！";
              this.downloadcode = "error";
            }
          }).catch((error) => {
            this.$alert(
              (error && error.response && error.response.data && error.response.data.msg) ||
                (error && error.message) ||
                "请求失败，请检查网络后重试",
              '模板安装错误提示',
              { confirmButtonText: '确定', closeOnClickModal: false }
            );
            this.downloadtxt = "检测失败！";
            this.downloadcode = "error";
          });
        },

        installationProgress() {
          
          axios.get(`install.php?step=4&action=2`).then((response) => {
            if (response.data.code == 200) {
              if (response.data.data.percent >= 100) {
                this.downloadtxt = "下载完成";
                this.downloadcode = "success";
                this.download = 100;
                
                this.installdecompression();
                return;
              }
              this.downloadtxt =
                "已下载：" +
                response.data.data.downloaded +
                "进度：" +
                response.data.data.percent +
                "%";
              this.downloadcode = "primary";
              this.download = response.data.data.percent;
              
              setTimeout(() => {
                this.installationProgress();
              }, 500);
            } else {
              this.$alert(response.data.msg, '模板安装错误提示', {
                confirmButtonText: '确定',
                closeOnClickModal: false,
                callback: action => {}
              });
              this.downloadtxt = "检测失败！";
              this.downloadcode = "error";
            }
          }).catch(() => {
            
            this.downloadtxt = "进度查询失败，正在重试...";
            setTimeout(() => {
              this.installationProgress();
            }, 1000);
          });
        },


        installdecompression() {
          this.installtxt = "安装中";
          this.install = 20;
          
          axios.get(`install.php?step=5`).then((response) => {
            if (response.data.code == 200 && response.data.msg == "success") {
              this.install = response.data.percent;
              this.stepBar = 3;
              this.downloadcode = "success";
              
              this.installtxt = "安装完成";
              this.installcode = "success";
              this.adminurl = response.data.adminurl;
            } else {
              this.$message({
                message: response.data.msg || "未知",
                type: "error",
              });
              this.downloadtxt = "检测失败！原因" + (response.data.msg || "未知");
              this.downloadcode = "error";
              
              this.installtxt = "安装失败：" + (response.data.msg || "未知");
              this.installcode = "error";
            }
          }).catch((error) => {
            this.$message({
              message:
                (error && error.response && error.response.data && error.response.data.msg) ||
                (error && error.message) ||
                "安装请求失败，请检查网络后重试",
              type: "error",
            });
            this.downloadtxt = "检测失败！原因安装请求失败";
            this.downloadcode = "error";
            this.installtxt = "安装失败：请求失败";
            this.installcode = "error";
          });
        },
      },
    });
  </script>
</body>

</html>