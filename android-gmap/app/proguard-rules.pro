# Add project specific ProGuard rules here.

# Keep Gson models
-keep class com.gmap.model.** { *; }

# Retrofit
-keepattributes Signature
-keepattributes *Annotation*
-keep class retrofit2.** { *; }
-keep class com.google.gson.** { *; }
