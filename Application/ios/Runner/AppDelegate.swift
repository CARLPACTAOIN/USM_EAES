import Flutter
import UIKit
import Darwin

@main
@objc class AppDelegate: FlutterAppDelegate {
  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    GeneratedPluginRegistrant.register(with: self)
    if let controller = window?.rootViewController as? FlutterViewController {
      let clock = FlutterMethodChannel(name: "edu.usm.eaes/monotonic_time", binaryMessenger: controller.binaryMessenger)
      clock.setMethodCallHandler { call, result in
        guard call.method == "elapsedMilliseconds" else { result(FlutterMethodNotImplemented); return }
        var info = mach_timebase_info_data_t()
        mach_timebase_info(&info)
        let ticks = mach_continuous_time()
        let nanos = (ticks / UInt64(info.denom)) * UInt64(info.numer) + (ticks % UInt64(info.denom)) * UInt64(info.numer) / UInt64(info.denom)
        result(Int64(nanos / 1_000_000))
      }
      let channel = FlutterMethodChannel(
        name: "edu.usm.eaes/device_identity",
        binaryMessenger: controller.binaryMessenger
      )
      channel.setMethodCallHandler { call, result in
        if call.method == "appVersion" {
          result(Bundle.main.object(forInfoDictionaryKey: "CFBundleShortVersionString") as? String)
          return
        }

        guard call.method == "deviceId" else {
          result(FlutterMethodNotImplemented)
          return
        }

        if let identifier = UIDevice.current.identifierForVendor?.uuidString,
           !identifier.isEmpty {
          result("ios:\(identifier)")
        } else {
          result(nil)
        }
      }
    }
    return super.application(application, didFinishLaunchingWithOptions: launchOptions)
  }
}
